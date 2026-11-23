<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$pdo = FstUcc\Backend\Config\Database::getMetierConnection();

$statement = $pdo->query('DESCRIBE utilisateurs_systeme');

foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $column) {
    echo $column['Field']
        . ' | '
        . $column['Type']
        . ' | NULL='
        . $column['Null']
        . ' | DEFAULT='
        . ($column['Default'] ?? 'NULL')
        . PHP_EOL;
}