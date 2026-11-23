<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$pdo = FstUcc\Backend\Config\Database::getMetierConnection();

$nombre = $pdo
    ->query('SELECT COUNT(*) FROM utilisateurs_systeme')
    ->fetchColumn();

echo "Nombre d'utilisateurs : " . $nombre . PHP_EOL;