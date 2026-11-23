<?php

declare(strict_types=1);

use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RecoveryCodeRepository;
use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$pdo = Database::getMetierConnection();

$encryptionService = new TotpSecretEncryptionService(
    $_ENV['APP_2FA_ENCRYPTION_KEY'] ?? ''
);

$totpRepository = new TotpRepository($pdo);
$recoveryRepository = new RecoveryCodeRepository($pdo);

$userId = null;
$failed = false;

try {
    // 1. Création de l'utilisateur temporaire.
    $identifier = 'test_recovery_' . bin2hex(random_bytes(6));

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

    // 2. Création de sa configuration 2FA.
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

    // 3. Génération et enregistrement des hachages.
    $codes = [
        'RECOVERY-TEST-001',
        'RECOVERY-TEST-002',
        'RECOVERY-TEST-003'
    ];

    $hashes = [];

    foreach ($codes as $code) {
        $hashes[] = password_hash($code, PASSWORD_DEFAULT);
    }

    $recoveryRepository->replaceForAuthentication(
        $authenticationId,
        $hashes
    );

    echo "3. Enregistrement des codes hachés : OK" . PHP_EOL;

    // 4. Vérification des codes enregistrés.
    $unusedCodes = $recoveryRepository
        ->findUnusedByAuthenticationId($authenticationId);

    if (count($unusedCodes) !== 3) {
        throw new RuntimeException('Le nombre de codes enregistrés est incorrect.');
    }

    foreach ($codes as $index => $code) {
        if (!password_verify($code, $unusedCodes[$index]['code_hash'])) {
            throw new RuntimeException('Un code ne correspond pas à son hachage.');
        }
    }

    echo "4. Récupération et vérification des trois codes : OK" . PHP_EOL;

    // 5. Première utilisation d'un code.
    $firstCodeId = (int) $unusedCodes[0]['id_code_recuperation'];

    if (!$recoveryRepository->markAsUsed($firstCodeId)) {
        throw new RuntimeException("Impossible de marquer le code comme utilisé.");
    }

    echo "5. Première utilisation du code : OK" . PHP_EOL;

    // 6. Vérification du refus de réutilisation.
    if ($recoveryRepository->markAsUsed($firstCodeId)) {
        throw new RuntimeException('Un code déjà utilisé a été accepté.');
    }

    echo "6. Refus de réutilisation du code : OK" . PHP_EOL;

    // 7. Vérification du nombre de codes restants.
    $remainingCodes = $recoveryRepository
        ->findUnusedByAuthenticationId($authenticationId);

    if (count($remainingCodes) !== 2) {
        throw new RuntimeException('Le nombre de codes restants est incorrect.');
    }

    echo "7. Vérification des codes restants : OK" . PHP_EOL;

    echo PHP_EOL . "Tous les tests des codes de récupération sont réussis." . PHP_EOL;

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