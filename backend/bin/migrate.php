<?php

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Database\MigrationRunner;

require dirname(__DIR__) . '/vendor/autoload.php';

AppBootstrap::boot();

$command = $argv[1] ?? 'status';

$projectRoot = dirname(__DIR__, 2);
$migrationsRoot = $projectRoot . DIRECTORY_SEPARATOR . 'database'
    . DIRECTORY_SEPARATOR . 'migrations';

$configurations = [
    'metier' => [
        'connection' => Database::getMetierConnection(),
        'directory' => $migrationsRoot . DIRECTORY_SEPARATOR . 'metier',
        'migration' => '001_creation_schema_initial.sql',
        'tables' => [
            'agents_centre',
            'candidats',
            'candidatures',
            'centres_collecte',
            'commissions_admission',
            'convocations',
            'decisions_admission',
            'deliberations',
            'depots',
            'dossiers_candidature',
            'filieres',
            'filieres_matieres',
            'journal_audit',
            'matieres',
            'pieces_justificatives',
            'publications_resultats',
            'resultats_individuels',
            'sessions_admission',
            'utilisateurs_systeme'
        ],
        'triggers' => [
            'trg_journal_audit_no_update',
            'trg_journal_audit_no_delete'
        ]
    ],

    'evaluation' => [
        'connection' => Database::getEvaluationConnection(),
        'directory' => $migrationsRoot . DIRECTORY_SEPARATOR . 'evaluation',
        'migration' => '001_creation_schema_initial.sql',
        'tables' => [
            'copies_examen',
            'correspondance_anonymat',
            'notes',
            'resultats_evaluation'
        ],
        'triggers' => []
    ]
];

if (!in_array($command, ['baseline', 'status', 'migrate'], true)) {
    echo "Commande inconnue : {$command}" . PHP_EOL;
    echo "Commandes disponibles : baseline, status, migrate" . PHP_EOL;
    exit(1);
}

foreach ($configurations as $name => $configuration) {
    echo PHP_EOL . '=== BASE DE DONNÉES : '
        . strtoupper($name) . ' ===' . PHP_EOL;

    $runner = new MigrationRunner(
        $configuration['connection'],
        $configuration['directory']
    );

    switch ($command) {
        case 'baseline':
            $runner->registerBaseline(
                $configuration['migration'],
                $configuration['tables'],
                $configuration['triggers']
            );
            break;

        case 'status':
            $runner->status();
            break;

        case 'migrate':
            $runner->migrate();
            break;
    }
}

echo PHP_EOL . "Opération terminée." . PHP_EOL;