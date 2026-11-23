<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use FstUcc\Backend\Config\Database;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

try {
    $metier = Database::getMetierConnection();

    echo "Connexion à la base métier : OK" . PHP_EOL;

    $evaluation = Database::getEvaluationConnection();

    echo "Connexion à la base d'évaluation : OK" . PHP_EOL;

} catch (Throwable $exception) {
    echo "Erreur : " . $exception->getMessage() . PHP_EOL;

    if ($exception->getPrevious() !== null) {
        echo "Détail : " . $exception->getPrevious()->getMessage() . PHP_EOL;
    }

    exit(1);
}