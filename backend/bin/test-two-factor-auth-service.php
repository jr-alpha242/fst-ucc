<?php

declare(strict_types=1);

use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RecoveryCodeRepository;
use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;
use FstUcc\Backend\Modules\Iam\Services\TotpService;
use FstUcc\Backend\Modules\Iam\Services\RecoveryCodeService;
use FstUcc\Backend\Modules\Iam\Services\TwoFactorAuthService;
use OTPHP\TOTP;

require dirname(__DIR__) . '/vendor/autoload.php';

\FstUcc\Backend\Bootstrap\AppBootstrap::boot();

$database = Database::getMetierConnection();
$userId = null;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo $message . " : OK" . PHP_EOL;
};

try {
    // 1. Charger la clé de chiffrement depuis .env.
    $envLines = file(dirname(__DIR__) . '/.env');
    $encryptionKey = '';

    foreach ($envLines as $line) {
        $line = trim($line);

        if (str_starts_with($line, 'APP_2FA_ENCRYPTION_KEY=')) {
            $encryptionKey = trim(
                substr($line, strlen('APP_2FA_ENCRYPTION_KEY='))
            );

            $encryptionKey = trim($encryptionKey, "\"'");
            break;
        }
    }

    $assert($encryptionKey !== '', '1. Lecture de la clé 2FA');

    // 2. Construire les services.
    $encryptionService = new TotpSecretEncryptionService($encryptionKey);
    $totpService = new TotpService($encryptionService);
    $totpRepository = new TotpRepository($database);
    $recoveryRepository = new RecoveryCodeRepository($database);
    $recoveryService = new RecoveryCodeService($recoveryRepository);

    $twoFactorService = new TwoFactorAuthService(
        $totpService,
        $encryptionService,
        $totpRepository,
        $recoveryService
    );

    // 3. Créer un utilisateur temporaire.
    $identifier = 'test-2fa-' . bin2hex(random_bytes(5));

    $statement = $database->prepare("
        INSERT INTO utilisateurs_systeme (
            identifiant_connexion,
            mot_de_passe_hash,
            role,
            statut_compte,
            id_centre
        ) VALUES (
            :identifier,
            :password,
            'CANDIDAT',
            'ACTIF',
            NULL
        )
    ");

    $statement->execute([
        'identifier' => $identifier,
        'password' => password_hash(
            'TemporaryPassword123!',
            PASSWORD_DEFAULT
        ),
    ]);

    $userId = (int) $database->lastInsertId();

    $assert($userId > 0, '2. Création de l’utilisateur temporaire');

    // 4. Démarrer la configuration 2FA.
    $setup = $twoFactorService->beginSetup(
        $userId,
        $identifier
    );

    $assert(
        !empty($setup['secret']) &&
        !empty($setup['qr_code_data_uri']),
        '3. Génération du secret et du QR code'
    );

    $assert(
        !$twoFactorService->isEnabled($userId),
        '4. Configuration initialement inactive'
    );

    // 5. Refuser un code incorrect.
    $invalidCodeRejected = false;

    try {
        $twoFactorService->confirmSetup($userId, 'ABCDEF');
    } catch (InvalidArgumentException $exception) {
        $invalidCodeRejected = true;
    }

    $assert(
        $invalidCodeRejected,
        '5. Rejet du code de confirmation incorrect'
    );

    // 6. Confirmer avec un vrai code TOTP.
    $totp = TOTP::createFromSecret($setup['secret']);
    $validCode = $totp->now();

    $recoveryCodes = $twoFactorService->confirmSetup(
        $userId,
        $validCode
    );

    $assert(
        count($recoveryCodes) === 10,
        '6. Activation et génération des dix codes de récupération'
    );

    $assert(
        $twoFactorService->isEnabled($userId),
        '7. Vérification de l’activation'
    );

    // 8. Tester la connexion avec un code TOTP.
    $loginCode = TOTP::createFromSecret($setup['secret'])->now();

    $assert(
        $twoFactorService->verifyLoginCode($userId, $loginCode),
        '8. Connexion avec un code TOTP'
    );

    // 9. Tester un code de récupération.
    $firstRecoveryCode = $recoveryCodes[0];

    $assert(
        $twoFactorService->verifyLoginCode(
            $userId,
            $firstRecoveryCode
        ),
        '9. Connexion avec un code de récupération'
    );

    // 10. Refuser la réutilisation du code.
    $assert(
        !$twoFactorService->verifyLoginCode(
            $userId,
            $firstRecoveryCode
        ),
        '10. Refus de réutilisation du code'
    );

    // 11. Refuser un code totalement incorrect.
    $assert(
        !$twoFactorService->verifyLoginCode(
            $userId,
            'ABCDEF'
        ),
        '11. Rejet d’un code de connexion incorrect'
    );

    echo PHP_EOL;
    echo "Tous les tests du service 2FA sont réussis." . PHP_EOL;

} catch (Throwable $exception) {
    echo PHP_EOL;
    echo "ÉCHEC : " . $exception->getMessage() . PHP_EOL;
    exitCode:
    $GLOBALS['test_failed'] = true;

} finally {
    if ($userId !== null) {
        $statement = $database->prepare("
            DELETE FROM utilisateurs_systeme
            WHERE id_utilisateur = :userId
        ");

        $statement->execute(['userId' => $userId]);

        echo "Nettoyage de l’utilisateur temporaire : OK" . PHP_EOL;
    }
}

if (!empty($GLOBALS['test_failed'])) {
    exit(1);
}