<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Audit\Repositories\AuditRepository;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Candidature\Repositories\AgentCentreRepository;
use FstUcc\Backend\Modules\Candidature\Repositories\CandidatureRepository;
use FstUcc\Backend\Modules\Candidature\Services\AgentCentreService;
use FstUcc\Backend\Modules\Candidature\Services\CandidatureService;
use FstUcc\Backend\Modules\Verification\Repositories\InstructionRepository;
use FstUcc\Backend\Modules\Verification\Services\InstructionService;
use FstUcc\Backend\Modules\Workflow\Repositories\WorkflowRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$database = Database::getMetierConnection();
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function assertWorkflow(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function withTransaction(PDO $database, callable $operation): mixed
{
    $database->beginTransaction();
    try {
        $result = $operation();
        $database->commit();
        return $result;
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $exception;
    }
}

function expectDomainFailure(callable $operation): void
{
    try {
        $operation();
    } catch (DomainException) {
        return;
    }

    throw new RuntimeException('La transition non autorisée a été acceptée.');
}

$temporaryTables = [
    "CREATE TEMPORARY TABLE utilisateurs_systeme (
        id_utilisateur INT UNSIGNED PRIMARY KEY,
        identifiant_connexion VARCHAR(100) NOT NULL,
        role VARCHAR(50) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE iam_user_roles (
        id_utilisateur INT UNSIGNED NOT NULL,
        role_code VARCHAR(64) NOT NULL,
        est_principal TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE journal_audit (
        id_audit BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        utilisateur VARCHAR(150) NOT NULL,
        id_utilisateur INT UNSIGNED NULL,
        role_utilisateur VARCHAR(64) NULL,
        objet VARCHAR(100) NOT NULL,
        module VARCHAR(40) NOT NULL,
        action VARCHAR(100) NOT NULL,
        ancienne_valeur LONGTEXT NULL,
        nouvelle_valeur LONGTEXT NULL,
        adresse_ip VARCHAR(45) NOT NULL,
        resultat TEXT NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE candidats (
        id_candidat INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_utilisateur INT UNSIGNED NULL,
        identifiant VARCHAR(100) NOT NULL,
        nom VARCHAR(100) NOT NULL,
        prenom VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL,
        telephone VARCHAR(30) NULL,
        date_naissance DATE NOT NULL,
        lieu_naissance VARCHAR(150) NOT NULL,
        sexe VARCHAR(20) NOT NULL,
        serie_bac VARCHAR(10) NOT NULL,
        statut_scolaire VARCHAR(30) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE filieres (
        id_filiere INT UNSIGNED PRIMARY KEY,
        libelle VARCHAR(120) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE sessions_admission (
        id_session INT UNSIGNED PRIMARY KEY,
        libelle VARCHAR(120) NOT NULL,
        annee_academique VARCHAR(9) NOT NULL,
        date_debut_depot DATE NOT NULL,
        date_limite_depot DATE NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE centres_collecte (
        id_centre INT UNSIGNED PRIMARY KEY,
        code VARCHAR(30) NOT NULL,
        libelle VARCHAR(120) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE candidatures (
        id_candidature INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        numero_candidature VARCHAR(100) NOT NULL,
        id_candidat INT UNSIGNED NOT NULL,
        id_filiere INT UNSIGNED NOT NULL,
        id_session INT UNSIGNED NOT NULL,
        etat_workflow VARCHAR(30) NOT NULL DEFAULT 'BROUILLON',
        date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE dossiers_candidature (
        id_dossier INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        numero_dossier VARCHAR(100) NOT NULL,
        id_candidature INT UNSIGNED NOT NULL,
        statut_conformite VARCHAR(30) NOT NULL DEFAULT 'EN_ATTENTE',
        delai_regularisation DATETIME NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE depots (
        id_depot INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        date_depot DATETIME NOT NULL,
        mode_depot VARCHAR(30) NOT NULL,
        id_candidature INT UNSIGNED NOT NULL,
        id_centre INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE pieces_justificatives (
        id_piece INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_dossier INT UNSIGNED NOT NULL,
        type VARCHAR(50) NOT NULL,
        statut_validite VARCHAR(30) NOT NULL,
        nom_original VARCHAR(255) NULL,
        nom_stockage VARCHAR(255) NULL,
        type_mime VARCHAR(100) NULL,
        taille_octets BIGINT UNSIGNED NULL,
        chemin_stockage VARCHAR(255) NULL,
        date_upload DATETIME NULL,
        date_verification DATE NULL,
        date_controle DATETIME NULL,
        motif_non_conformite TEXT NULL,
        id_verificateur INT UNSIGNED NULL
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE instructions_dossier (
        id_instruction BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_candidature INT UNSIGNED NOT NULL,
        id_utilisateur INT UNSIGNED NULL,
        role_utilisateur VARCHAR(64) NOT NULL,
        type_decision VARCHAR(80) NOT NULL,
        resultat VARCHAR(80) NOT NULL,
        motif TEXT NULL,
        id_piece INT UNSIGNED NULL,
        id_centre_origine INT UNSIGNED NULL,
        id_centre_destination INT UNSIGNED NULL,
        date_decision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE historique_etats_candidature (
        id_historique BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_candidature INT UNSIGNED NOT NULL,
        ancien_etat VARCHAR(30) NULL,
        nouvel_etat VARCHAR(30) NOT NULL,
        id_utilisateur INT UNSIGNED NULL,
        motif TEXT NULL,
        date_transition DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE evenements_metier (
        id_evenement BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_candidature INT UNSIGNED NOT NULL,
        id_utilisateur INT UNSIGNED NULL,
        code_evenement VARCHAR(100) NOT NULL,
        donnees JSON NOT NULL,
        date_emission DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB"
];

try {
    foreach ($temporaryTables as $sql) {
        $database->exec($sql);
    }

    $database->exec(
        "INSERT INTO utilisateurs_systeme
            (id_utilisateur, identifiant_connexion, role)
         VALUES
            (11, 'candidat-test', 'CANDIDAT'),
            (12, 'agent-test', 'AGENT_CENTRE'),
            (13, 'secretaire-test', 'SECRETAIRE_ACADEMIQUE'),
            (14, 'candidat-rollback-test', 'CANDIDAT')"
    );
    $database->exec(
        "INSERT INTO candidats
            (id_candidat, id_utilisateur, identifiant, nom, prenom, email,
             date_naissance, lieu_naissance, sexe, serie_bac, statut_scolaire)
         VALUES
            (11, 11, 'CAND-TEST-11', 'Candidat', 'En ligne',
             'online@example.test', '2000-01-01', 'Ville', 'MASCULIN',
             'D', 'TITULAIRE_BAC'),
            (12, NULL, 'CAND-TEST-12', 'Candidat', 'Physique',
             'physical@example.test', '2000-01-01', 'Ville', 'FEMININ',
             'C', 'ELEVE_TERMINALE')"
    );
    $database->exec(
        "INSERT INTO filieres (id_filiere, libelle)
         VALUES (1, 'Filière test')"
    );
    $database->exec(
        "INSERT INTO sessions_admission
            (id_session, libelle, annee_academique,
             date_debut_depot, date_limite_depot)
         VALUES
            (1, 'Session test', '2025-2026',
             DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY),
             DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY))"
    );
    $database->exec(
        "INSERT INTO centres_collecte (id_centre, code, libelle)
         VALUES (1, 'TEST', 'Centre test')"
    );

    $workflowRepository = new WorkflowRepository($database);
    $auditService = new AuditService(new AuditRepository($database));
    $workflow = new WorkflowService(
        $database,
        $workflowRepository,
        $auditService
    );
    $candidatureService = new CandidatureService(
        new CandidatureRepository($database),
        $database,
        $workflow
    );
    $agentService = new AgentCentreService(
        $database,
        new AgentCentreRepository($database),
        $workflow
    );
    $instructionService = new InstructionService(
        $database,
        new InstructionRepository($database),
        $workflow,
        $auditService
    );

    $online = $candidatureService->create(11, 1, 1);
    $onlineId = (int) $online['id_candidature'];
    $submitted = $candidatureService->submit(
        11,
        $onlineId,
        1,
        '127.0.0.1'
    );
    assertWorkflow(
        $submitted['etat_workflow'] === 'SOUMIS'
        && $submitted['mode_depot'] === 'EN_LIGNE',
        'La soumission en ligne n’a pas validé la candidature.'
    );
    $submissionEvent = $database->prepare(
        "SELECT donnees FROM evenements_metier
         WHERE id_candidature = :id
         ORDER BY id_evenement DESC LIMIT 1"
    );
    $submissionEvent->execute(['id' => $onlineId]);
    $submissionPayload = json_decode(
        (string) $submissionEvent->fetchColumn(),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    assertWorkflow(
        $submissionPayload['ancien_etat'] === 'BROUILLON'
        && $submissionPayload['nouvel_etat'] === 'SOUMIS',
        'La soumission n’a pas persisté son événement métier.'
    );

    $physical = $agentService->register(
        12,
        1,
        [
            'nom' => 'Candidat',
            'prenom' => 'Physique',
            'email' => 'physical@example.test',
            'sexe' => 'FEMININ',
            'date_naissance' => '2000-01-01',
            'lieu_naissance' => 'Ville',
            'serie_bac' => 'C',
            'statut_scolaire' => 'ELEVE_TERMINALE',
            'id_filiere' => 1,
            'id_session' => 1
        ],
        '127.0.0.1'
    );
    assertWorkflow(
        $physical['mode_depot'] === 'PHYSIQUE'
        && $physical['etat_workflow'] === 'SOUMIS'
        && (int) $database->query(
            'SELECT COUNT(*) FROM evenements_metier
             WHERE id_candidature = ' . (int) $physical['id_candidature']
        )->fetchColumn() === 1,
        'L’enregistrement physique n’a pas soumis la candidature.'
    );

    $instructionService->requestCorrection(
        1,
        13,
        'SECRETAIRE_ACADEMIQUE',
        $onlineId,
        'Pièce illisible',
        7,
        '127.0.0.1'
    );
    $correctionEvent = $database->prepare(
        "SELECT donnees FROM evenements_metier
         WHERE id_candidature = :id
         ORDER BY id_evenement DESC LIMIT 1"
    );
    $correctionEvent->execute(['id' => $onlineId]);
    $eventPayload = json_decode(
        (string) $correctionEvent->fetchColumn(),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    assertWorkflow(
        $eventPayload['ancien_etat'] === 'SOUMIS'
        && $eventPayload['nouvel_etat'] === 'A_CORRIGER'
        && $eventPayload['motif'] === 'Pièce illisible',
        'L’événement de correction ne correspond pas à la transition validée.'
    );

    withTransaction(
        $database,
        fn() => $workflow->regularize(11, $onlineId, '127.0.0.1')
    );
    $historyStatement = $database->prepare(
        'SELECT ancien_etat, nouvel_etat, motif
         FROM historique_etats_candidature
         WHERE id_candidature = :id
         ORDER BY id_historique'
    );
    $historyStatement->execute(['id' => $onlineId]);
    $history = $historyStatement->fetchAll(PDO::FETCH_ASSOC);
    assertWorkflow(
        count($history) === 3
        && $history[1]['motif'] === 'Pièce illisible'
        && $history[2]['nouvel_etat'] === 'EN_VERIFICATION',
        'L’historique des transitions est incomplet ou incohérent.'
    );

    $eligible = $database->prepare(
        "INSERT INTO candidatures
            (numero_candidature, id_candidat, id_filiere, id_session,
             etat_workflow)
         VALUES ('CAND-ELIGIBLE-TEST', 12, 1, 1, 'EN_VERIFICATION')"
    );
    $eligible->execute();
    $eligibleId = (int) $database->lastInsertId();
    $dossier = $database->prepare(
        "INSERT INTO dossiers_candidature
            (numero_dossier, id_candidature, statut_conformite)
         VALUES ('DOS-ELIGIBLE-TEST', :id, 'CONFORME')"
    );
    $dossier->execute(['id' => $eligibleId]);
    $eligibleDossierId = (int) $database->lastInsertId();
    $deposit = $database->prepare(
        "INSERT INTO depots
            (date_depot, mode_depot, id_candidature, id_centre)
         VALUES (CURRENT_TIMESTAMP, 'PHYSIQUE', :id, 1)"
    );
    $deposit->execute(['id' => $eligibleId]);
    $piece = $database->prepare(
        "INSERT INTO pieces_justificatives
            (id_dossier, type, statut_validite, nom_stockage,
             chemin_stockage)
         VALUES (:dossier, :type, 'CONFORME', 'piece.pdf', 'test/piece.pdf')"
    );
    foreach ([
        'PHOTO_IDENTITE',
        'ACTE_NAISSANCE',
        'ATTESTATION_TERMINALE',
        'RELEVE_BAC',
        'DIPLOME_BAC'
    ] as $type) {
        $piece->execute([
            'dossier' => $eligibleDossierId,
            'type' => $type
        ]);
    }
    $profileDecision = $database->prepare(
        "INSERT INTO instructions_dossier
            (id_candidature, id_utilisateur, role_utilisateur,
             type_decision, resultat)
         VALUES (:id, 13, 'SECRETAIRE_ACADEMIQUE',
                 'ELIGIBILITE_PROFIL', 'ELIGIBLE')"
    );
    $profileDecision->execute(['id' => $eligibleId]);

    $instructionService->declareEligible(
        1,
        13,
        'SECRETAIRE_ACADEMIQUE',
        $eligibleId,
        'Contrôles satisfaits',
        '127.0.0.1'
    );
    $instructionService->reject(
        1,
        13,
        'SECRETAIRE_ACADEMIQUE',
        $eligibleId,
        'Décision motivée de test',
        '127.0.0.1'
    );
    $decisionHistory = $database->prepare(
        'SELECT nouvel_etat, motif
         FROM historique_etats_candidature
         WHERE id_candidature = :id
         ORDER BY id_historique'
    );
    $decisionHistory->execute(['id' => $eligibleId]);
    $decisions = $decisionHistory->fetchAll(PDO::FETCH_ASSOC);
    assertWorkflow(
        $decisions[0]['nouvel_etat'] === 'ELIGIBLE'
        && $decisions[0]['motif'] === 'Contrôles satisfaits'
        && $decisions[1]['nouvel_etat'] === 'REJETE'
        && $decisions[1]['motif'] === 'Décision motivée de test',
        'Les décisions d’éligibilité ou de rejet ne sont pas historisées.'
    );

    $eventsBeforeDeniedTransition = (int) $database->query(
        'SELECT COUNT(*) FROM evenements_metier'
    )->fetchColumn();
    expectDomainFailure(
        fn() => withTransaction(
            $database,
            fn() => $workflow->regularize(
                11,
                $onlineId,
                '127.0.0.1'
            )
        )
    );
    assertWorkflow(
        (int) $database->query('SELECT COUNT(*) FROM evenements_metier')
            ->fetchColumn() === $eventsBeforeDeniedTransition,
        'Une transition refusée a tout de même émis un événement.'
    );

    $database->exec('DROP TEMPORARY TABLE evenements_metier');
    $database->exec(
        "CREATE TEMPORARY TABLE evenements_metier (
            id_evenement BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            id_candidature INT UNSIGNED NOT NULL,
            id_utilisateur INT UNSIGNED NULL,
            code_evenement VARCHAR(100) NOT NULL,
            donnees JSON NOT NULL,
            date_emission DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT chk_force_event_failure
                CHECK (code_evenement = 'EVENEMENT_AUTORISE')
        ) ENGINE=InnoDB"
    );
    $database->exec(
        "INSERT INTO candidats
            (id_candidat, id_utilisateur, identifiant, nom, prenom, email,
             date_naissance, lieu_naissance, sexe, serie_bac, statut_scolaire)
         VALUES
            (13, 14, 'CAND-ROLLBACK-TEST', 'Candidat', 'Rollback',
             'rollback@example.test', '2000-01-01', 'Ville', 'MASCULIN',
             'D', 'TITULAIRE_BAC')"
    );
    $rollbackApplication = $candidatureService->create(14, 1, 1);
    $rollbackId = (int) $rollbackApplication['id_candidature'];
    try {
        $candidatureService->submit(
            14,
            $rollbackId,
            1,
            '127.0.0.1'
        );
        throw new RuntimeException(
            'La soumission aurait dû échouer lors de la persistance événementielle.'
        );
    } catch (Throwable $exception) {
        if (str_contains(
            $exception->getMessage(),
            'La soumission aurait dû échouer'
        )) {
            throw $exception;
        }
    }
    $state = $database->prepare(
        'SELECT etat_workflow FROM candidatures WHERE id_candidature = :id'
    );
    $state->execute(['id' => $rollbackId]);
    $depositCount = $database->prepare(
        'SELECT COUNT(*) FROM depots WHERE id_candidature = :id'
    );
    $depositCount->execute(['id' => $rollbackId]);
    $historyCount = $database->prepare(
        'SELECT COUNT(*) FROM historique_etats_candidature
         WHERE id_candidature = :id'
    );
    $historyCount->execute(['id' => $rollbackId]);
    assertWorkflow(
        $state->fetchColumn() === 'BROUILLON'
        && (int) $depositCount->fetchColumn() === 0
        && (int) $historyCount->fetchColumn() === 0
        && !$database->inTransaction(),
        'Le rollback n’a pas annulé la soumission, le dépôt ou l’historique.'
    );

    echo "Workflow transactionnel : 7 vérifications réussies." . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'ÉCHEC : ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
