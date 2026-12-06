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

$metierMigrations = [
    'metier/001_creation_schema_initial.sql',
    'metier/002_creation_tables_2fa.sql',
    'metier/003_creation_table_limites_authentification.sql',
    'metier/003a_utilisateurs_systeme_email.sql',
    '004_gestion_jetons_compte.sql',
    '005_amelioration_jetons_compte.sql',
    '006_unicite_emails.sql',
    '007_limitation_activation_reinitialisation.sql',
    'metier/008_reactivation_et_version_auth.sql',
    'metier/009_profil_candidat_sexe_serie_equivalente.sql',
    'metier/010_gestion_roles_habilitations.sql',
    'metier/011_audit_structure_et_separation_dsi.sql',
    'metier/012_recuperation_autonome_2fa.sql',
    'metier/013_permissions_p2_candidatures.sql',
    'metier/014_permissions_et_instruction_p3.sql',
    'metier/015_salles_convocation_p4.sql',
    'metier/016_permissions_evaluation_p5.sql',
    'metier/017_packages_p6_p12.sql',
    'metier/018_cloture_anonymat_p6.sql',
    'metier/019_finalisation_p7_p12.sql',
    'metier/020_evenements_metier.sql',
    'metier/021_permission_resultats_api_dsi.sql',
    'metier/022_verification_email_inscription_candidat.sql'
];

$evaluationMigrations = [
    'evaluation/001_creation_schema_initial.sql',
    'evaluation/002_anonymat_evaluation_p5.sql'
];

$configurations = [
    'metier' => [
        'connection' => Database::getMetierConnection(),
        'legacy_schema' => 'app_metier',
        'files' => $metierMigrations,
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
        ],
        'columns' => [
            'utilisateurs_systeme' => [
                'id_utilisateur',
                'identifiant_connexion',
                'mot_de_passe_hash',
                'role',
                'statut_compte',
                'id_centre'
            ],
            'candidats' => [
                'id_candidat',
                'id_utilisateur',
                'identifiant',
                'email'
            ],
            'candidatures' => [
                'id_candidature',
                'etat_workflow',
                'id_candidat',
                'id_filiere',
                'id_session'
            ],
            'journal_audit' => [
                'id_audit',
                'horodatage',
                'utilisateur',
                'action',
                'adresse_ip',
                'resultat'
            ]
        ]
    ],

    'evaluation' => [
        'connection' => Database::getEvaluationConnection(),
        'legacy_schema' => 'app_evaluation',
        'files' => $evaluationMigrations,
        'migration' => '001_creation_schema_initial.sql',
        'tables' => [
            'copies_examen',
            'correspondance_anonymat',
            'notes',
            'resultats_evaluation'
        ],
        'triggers' => [],
        'columns' => [
            'copies_examen' => [
                'id_copie',
                'numero_anonymat',
                'id_matiere'
            ],
            'notes' => [
                'id_note',
                'valeur',
                'bareme',
                'id_copie'
            ]
        ]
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
        $migrationsRoot,
        $configuration['files'],
        $configuration['legacy_schema']
    );

    switch ($command) {
        case 'baseline':
            $runner->registerBaseline(
                $configuration['migration'],
                $configuration['tables'],
                $configuration['triggers'],
                $configuration['columns']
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