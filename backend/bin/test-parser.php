<?php

require dirname(__DIR__) . '/vendor/autoload.php';

$files = [
    'metier' => dirname(__DIR__, 2) . '/database/migrations/metier/001_creation_schema_initial.sql',
    'evaluation' => dirname(__DIR__, 2) . '/database/migrations/evaluation/001_creation_schema_initial.sql',
];

foreach ($files as $name => $path) {
    if (!file_exists($path)) {
        echo "ERREUR : fichier introuvable : {$path}" . PHP_EOL;
        continue;
    }

    $sql = file_get_contents($path);

    $statements = \FstUcc\Backend\Database\SqlStatementParser::split($sql);

    echo strtoupper($name) . ' : ' . count($statements) . ' instructions SQL détectées' . PHP_EOL;

    foreach (array_slice($statements, 0, 3) as $index => $statement) {
        $preview = preg_replace('/\s+/', ' ', $statement);

        echo '  ' . ($index + 1) . '. ' . substr($preview, 0, 100) . PHP_EOL;
    }
}