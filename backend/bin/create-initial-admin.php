<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;

try {
    AppBootstrap::boot();

    $identifier = getenv('FST_ADMIN_IDENTIFIER');
    $password = getenv('FST_ADMIN_PASSWORD');

    if (!$identifier || strlen($identifier) > 100) {
        throw new RuntimeException('Identifiant invalide.');
    }

    if (!$password || strlen($password) < 12) {
        throw new RuntimeException('Le mot de passe doit contenir au moins 12 caracteres.');
    }

    $pdo = Database::getMetierConnection();
    $pdo->beginTransaction();

    $count = (int) $pdo->query(
        'SELECT COUNT(*) FROM utilisateurs_systeme'
    )->fetchColumn();

    if ($count !== 0) {
        throw new RuntimeException(
            'La table contient deja des utilisateurs. Creation initiale annulee.'
        );
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($hash === false) {
        throw new RuntimeException('Impossible de hacher le mot de passe.');
    }

    $stmt = $pdo->prepare(
        "INSERT INTO utilisateurs_systeme
        (identifiant_connexion, mot_de_passe_hash, role, statut_compte, id_centre)
        VALUES (:identifiant, :mot_de_passe, 'ADMINISTRATEUR', 'ACTIF', NULL)"
    );

    $stmt->execute([
        'identifiant' => $identifier,
        'mot_de_passe' => $hash,
    ]);

    $id = (int) $pdo->lastInsertId();
    $pdo->commit();

    echo "Compte administrateur cree avec succes.\n";
    echo "ID : {$id}\n";
    echo "Identifiant : {$identifier}\n";

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "ERREUR : " . $e->getMessage() . "\n");
    exit(1);
}