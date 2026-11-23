<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;

try {
    AppBootstrap::boot();

    $pdo = Database::getMetierConnection();

    $repository = new UserRepository($pdo);

    $user = $repository->findByIdentifiantConnexion('fst-ucc');

    if ($user === null) {
        throw new RuntimeException('Utilisateur introuvable.');
    }

    echo "Utilisateur trouve.\n";
    echo "Identifiant : " . $user->getIdentifiantConnexion() . "\n";
    echo "Adresse e-mail : " . ($user->getEmail() ?? 'Aucune adresse') . "\n";
    echo "Role : " . $user->getRole() . "\n";

} catch (Throwable $e) {
    fwrite(STDERR, "ERREUR : " . $e->getMessage() . "\n");
    exit(1);
}
