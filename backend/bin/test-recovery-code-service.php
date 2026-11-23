<?php

declare(strict_types=1);

use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RecoveryCodeRepository;
use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;
use FstUcc\Backend\Modules\Iam\Services\RecoveryCodeService;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$pdo = Database::getMetierConnection();

$encryptionService = new TotpSecretEncryptionService(
    $_ENV['APP_2FA_ENCRYPTION_KEY'] ?? ''
);

$totpRepository = new TotpRepository($pdo);
$recoveryRepository = new RecoveryCodeRepository($pdo);

$recoveryService = new RecoveryCodeService($recoveryRepository);

$userId = null;
$failed = false;

try {
    // 1. Création de l'utilisateur temporaire.
    $identifier = 'test_service_' . bin2hex(random_bytes(6));

    $statement = $pdo->prepare("
        INSERT INTO utilisateurs_systeme (
            identifiant_connexion,
            mot_de_passe_hash,
            role,
            statut_compte,
            id_centre
        )
        VALUES (
            :identifiant,
            :password,
            'CANDIDAT',
            'ACTIF',
            NULL
        )
    ");

    $statement->execute([
        'identifiant' => $identifier,
        'password' => password_hash(
            bin2hex(random_bytes(16)),
            PASSWORD_DEFAULT
        )
    ]);

    $userId = (int) $pdo->lastInsertId();

    echo "1. Création de l'utilisateur temporaire : OK" . PHP_EOL;

    // 2. Création de la configuration 2FA.
    $encryptedSecret = $encryptionService->encrypt(
        'SECRET_TEST_' . bin2hex(random_bytes(16))
    );

    $totpRepository->savePendingSetup($userId, $encryptedSecret);

    $configuration = $totpRepository->findByUserId($userId);

    if ($configuration === null) {
        throw new RuntimeException('Configuration 2FA introuvable.');
    }

    $authenticationId = (int) $configuration['id_authentification_2fa'];

    echo "2. Création de la configuration 2FA : OK" . PHP_EOL;

    // 3. Génération des dix codes.
    $codes = $recoveryService->generateForAuthentication(
        $authenticationId
    );

    if (count($codes) !== 10) {
        throw new RuntimeException('Le service ne génère pas dix codes.');
    }

    foreach ($codes as $code) {
        if (
            preg_match(
                '/\A[A-F0-9]{4}(?:-[A-F0-9]{4}){2}\z/',
                $code
            ) !== 1
        ) {
            throw new RuntimeException('Format de code incorrect.');
        }
    }

    echo "3. Génération des dix codes : OK" . PHP_EOL;

    // 4. Vérification du stockage sous forme de hachages.
    $storedCodes = $recoveryRepository
        ->findUnusedByAuthenticationId($authenticationId);

    if (count($storedCodes) !== 10) {
        throw new RuntimeException('Les dix codes ne sont pas enregistrés.');
    }

    foreach ($storedCodes as $storedCode) {
        $hash = $storedCode['code_hash'];

        if (
            $hash === '' ||
            !str_starts_with($hash, '$')
        ) {
            throw new RuntimeException("Un code n'est pas correctement haché.");
        }
    }

    echo "4. Enregistrement des dix codes hachés : OK" . PHP_EOL;

    // 5. Validation d'un code correct.
    $firstCode = $codes[0];

    if (!$recoveryService->verifyAndConsume(
        $authenticationId,
        $firstCode
    )) {
        throw new RuntimeException('Le code valide a été refusé.');
    }

    echo "5. Validation et consommation d'un code : OK" . PHP_EOL;

    // 6. Rejet d'un code incorrect.
    if ($recoveryService->verifyAndConsume(
        $authenticationId,
        'INVALID'
    )) {
        throw new RuntimeException('Un code incorrect a été accepté.');
    }

    echo "6. Rejet d'un code incorrect : OK" . PHP_EOL;

    // 7. Refus de réutilisation.
    if ($recoveryService->verifyAndConsume(
        $authenticationId,
        $firstCode
    )) {
        throw new RuntimeException('Un code déjà utilisé a été accepté.');
    }

    echo "7. Refus de réutilisation d'un code : OK" . PHP_EOL;

    // 8. Vérification des neuf codes restants.
    $remainingCodes = $recoveryRepository
        ->findUnusedByAuthenticationId($authenticationId);

    if (count($remainingCodes) !== 9) {
        throw new RuntimeException('Le nombre de codes restants est incorrect.');
    }

    echo "8. Vérification des neuf codes restants : OK" . PHP_EOL;

    echo PHP_EOL . "Tous les tests du service sont réussis." . PHP_EOL;

} catch (Throwable $exception) {
    $failed = true;

    echo PHP_EOL . "ÉCHEC : " . $exception->getMessage() . PHP_EOL;

} finally {
    if ($userId !== null) {
        try {
            $cleanup = $pdo->prepare("
                DELETE FROM utilisateurs_systeme
                WHERE id_utilisateur = :id
            ");

            $cleanup->execute(['id' => $userId]);

            echo "Nettoyage de l'utilisateur temporaire : OK" . PHP_EOL;

        } catch (Throwable $cleanupException) {
            $failed = true;

            echo "ERREUR DE NETTOYAGE : "
                . $cleanupException->getMessage()
                . PHP_EOL;
        }
    }
}

if ($failed) {
    exit(1);
}
