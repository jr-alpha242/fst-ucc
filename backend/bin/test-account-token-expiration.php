<?php

declare(strict_types=1);

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Iam\Repositories\AccountTokenRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

AppBootstrap::boot();
$database = Database::getMetierConnection();
$identifier = 'test-token-' . bin2hex(random_bytes(6));

try {
    $database->beginTransaction();
    $statement = $database->prepare("
        INSERT INTO utilisateurs_systeme (
            identifiant_connexion,
            email,
            mot_de_passe_hash,
            role,
            statut_compte,
            id_centre
        ) VALUES (
            :identifier,
            :email,
            :password,
            'CANDIDAT',
            'ACTIF',
            NULL
        )
    ");
    $statement->execute([
        'identifier' => $identifier,
        'email' => $identifier . '@example.test',
        'password' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)
    ]);

    $userId = (int) $database->lastInsertId();
    $repository = new AccountTokenRepository($database);
    $rawToken = bin2hex(random_bytes(32));
    $repository->createToken(
        $userId,
        'REINITIALISATION_MDP',
        hash('sha256', $rawToken),
        1
    );

    $token = $repository->findValidTokenForUpdate(
        hash('sha256', $rawToken),
        'REINITIALISATION_MDP'
    );

    if ($token === null) {
        throw new RuntimeException(
            'Un jeton créé à l’instant n’est pas considéré comme valide.'
        );
    }

    echo "Jeton valide immédiatement après création : OK" . PHP_EOL;
    $database->rollBack();
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    fwrite(STDERR, 'ÉCHEC : ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
