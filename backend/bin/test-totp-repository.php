<?php

declare(strict_types=1);

use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$pdo = Database::getMetierConnection();

$encodedKey = $_ENV['APP_2FA_ENCRYPTION_KEY'] ?? '';

if ($encodedKey === '') {
    throw new RuntimeException('Clé de chiffrement absente.');
}

$encryptionService = new TotpSecretEncryptionService($encodedKey);
$repository = new TotpRepository($pdo);

$userId = null;

try {
    // 1. Création d'un utilisateur temporaire.
    $identifier = 'test_totp_' . bin2hex(random_bytes(6));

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

    // 2. Enregistrement du secret chiffré.
    $originalSecret = 'SECRET_TEST_' . bin2hex(random_bytes(16));
    $encryptedSecret = $encryptionService->encrypt($originalSecret);

    $repository->savePendingSetup($userId, $encryptedSecret);

    echo "2. Enregistrement du secret chiffré : OK" . PHP_EOL;

    // 3. Récupération et vérification du secret.
    $configuration = $repository->findByUserId($userId);

    if ($configuration === null) {
        throw new RuntimeException('Configuration 2FA introuvable.');
    }

    if ((bool) $configuration['est_active']) {
        throw new RuntimeException('La configuration devrait être en attente.');
    }

    $decryptedSecret = $encryptionService->decrypt(
        $configuration['secret_totp_chiffre']
    );

    if ($decryptedSecret !== $originalSecret) {
        throw new RuntimeException('Le secret récupéré est incorrect.');
    }

    echo "3. Récupération et déchiffrement du secret : OK" . PHP_EOL;

    // 4. Activation de la 2FA.
    if (!$repository->activateByUserId($userId)) {
        throw new RuntimeException("Échec de l'activation 2FA.");
    }

    $configuration = $repository->findByUserId($userId);

    if (
        $configuration === null ||
        !(bool) $configuration['est_active'] ||
        $configuration['date_activation'] === null
    ) {
        throw new RuntimeException("État d'activation incorrect.");
    }

    echo "4. Activation de la 2FA : OK" . PHP_EOL;

    // 5. Mise à jour de la dernière utilisation.
    if (!$repository->updateLastUsed($userId)) {
        throw new RuntimeException('Échec de la mise à jour.');
    }

    $configuration = $repository->findByUserId($userId);

    if (
        $configuration === null ||
        $configuration['derniere_utilisation'] === null
    ) {
        throw new RuntimeException('Date de dernière utilisation absente.');
    }

    echo "5. Mise à jour de la dernière utilisation : OK" . PHP_EOL;

    echo PHP_EOL . "Tous les tests du dépôt sont réussis." . PHP_EOL;

} catch (Throwable $exception) {
    echo PHP_EOL . "ÉCHEC : " . $exception->getMessage() . PHP_EOL;
    exit(1);

} finally {
    // Suppression de l'utilisateur temporaire.
    if ($userId !== null) {
        $cleanup = $pdo->prepare("
            DELETE FROM utilisateurs_systeme
            WHERE id_utilisateur = :id
        ");

        $cleanup->execute(['id' => $userId]);

        echo "Nettoyage de l'utilisateur temporaire : OK" . PHP_EOL;
    }
}