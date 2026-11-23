-- =====================================================================
-- FST-UCC — MPD — Schéma app_metier
-- Migration 001 : création du schéma initial
-- SGBD : MySQL 8 / MariaDB 10.11 — InnoDB, utf8mb4
-- Conventions : tables et colonnes en snake_case au pluriel ; dates stockées en UTC
--   (le serveur et la session doivent utiliser time_zone = '+00:00').
-- RG5 : aucune clé étrangère ne relie ce schéma à app_evaluation.
-- =====================================================================


-- ---------------------------------------------------------------------
-- Référentiels
-- ---------------------------------------------------------------------
CREATE TABLE centres_collecte (
  id_centre     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  code          VARCHAR(20)   NOT NULL,
  libelle       VARCHAR(150)  NOT NULL,
  localisation  VARCHAR(150)  NULL,
  type_centre   VARCHAR(50)   NOT NULL,
  PRIMARY KEY (id_centre),
  UNIQUE KEY uq_centres_collecte_code (code)
) ENGINE=InnoDB;

CREATE TABLE filieres (
  id_filiere   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  code         VARCHAR(20)   NOT NULL,
  libelle      VARCHAR(150)  NOT NULL,
  description  TEXT          NULL,
  PRIMARY KEY (id_filiere),
  UNIQUE KEY uq_filieres_code (code)
) ENGINE=InnoDB;

CREATE TABLE matieres (
  id_matiere   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  code         VARCHAR(20)   NOT NULL,
  libelle      VARCHAR(150)  NOT NULL,
  description  TEXT          NULL,
  PRIMARY KEY (id_matiere),
  UNIQUE KEY uq_matieres_code (code)
) ENGINE=InnoDB;

CREATE TABLE filieres_matieres (
  id_filiere   INT UNSIGNED   NOT NULL,
  id_matiere   INT UNSIGNED   NOT NULL,
  coefficient  DECIMAL(4,2)   NOT NULL DEFAULT 1.00,
  PRIMARY KEY (id_filiere, id_matiere),
  CONSTRAINT fk_filieres_matieres_filiere FOREIGN KEY (id_filiere)
    REFERENCES filieres (id_filiere) ON DELETE CASCADE,
  CONSTRAINT fk_filieres_matieres_matiere FOREIGN KEY (id_matiere)
    REFERENCES matieres (id_matiere) ON DELETE CASCADE,
  CONSTRAINT ck_filieres_matieres_coefficient CHECK (coefficient > 0)
) ENGINE=InnoDB;

CREATE TABLE sessions_admission (
  id_session         INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  libelle            VARCHAR(150)   NOT NULL,
  date_debut_depot   DATE           NOT NULL,
  date_limite_depot  DATE           NOT NULL,
  date_test          DATE           NOT NULL,
  annee_academique   VARCHAR(9)     NOT NULL,            -- ex. 2026-2027
  seuil_reussite     DECIMAL(5,2)   NULL,                -- RG6 : fixé par la commission, jamais figé
  PRIMARY KEY (id_session),
  CONSTRAINT ck_sessions_admission_depot CHECK (date_debut_depot <= date_limite_depot),
  CONSTRAINT ck_sessions_admission_test  CHECK (date_limite_depot <= date_test)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- IAM
-- ---------------------------------------------------------------------
CREATE TABLE utilisateurs_systeme (
  id_utilisateur         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  identifiant_connexion  VARCHAR(100)  NOT NULL,
  mot_de_passe_hash      VARCHAR(255)  NOT NULL,         -- haché (password_hash), jamais en clair
  role                   ENUM('CANDIDAT','AGENT_CENTRE','AGENT_ADMINISTRATIF','SECRETAIRE_ACADEMIQUE',
                              'CORRECTEUR','MEMBRE_COMMISSION','RESPONSABLE_FACULTE',
                              'ADMINISTRATEUR','DSI') NOT NULL,
  statut_compte          ENUM('ACTIF','SUSPENDU','DESACTIVE') NOT NULL DEFAULT 'ACTIF',
  id_centre              INT UNSIGNED  NULL,
  PRIMARY KEY (id_utilisateur),
  UNIQUE KEY uq_utilisateurs_systeme_identifiant (identifiant_connexion),
  CONSTRAINT fk_utilisateurs_systeme_centre FOREIGN KEY (id_centre)
    REFERENCES centres_collecte (id_centre)
) ENGINE=InnoDB;

CREATE TABLE agents_centre (
  id_agent   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  nom        VARCHAR(150)  NOT NULL,
  role       VARCHAR(50)   NOT NULL,
  id_centre  INT UNSIGNED  NOT NULL,                     -- RG9 : un agent n'agit que sur son centre
  PRIMARY KEY (id_agent),
  KEY idx_agents_centre_centre (id_centre),
  CONSTRAINT fk_agents_centre_centre FOREIGN KEY (id_centre)
    REFERENCES centres_collecte (id_centre)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Candidature et instruction
-- ---------------------------------------------------------------------
CREATE TABLE candidats (
  id_candidat      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_utilisateur   INT UNSIGNED  NOT NULL,
  identifiant      VARCHAR(50)   NOT NULL,
  nom              VARCHAR(100)  NOT NULL,
  prenom           VARCHAR(100)  NOT NULL,
  email            VARCHAR(150)  NOT NULL,
  telephone        VARCHAR(30)   NULL,
  date_naissance   DATE          NOT NULL,
  lieu_naissance   VARCHAR(150)  NOT NULL,
  serie_bac        VARCHAR(10)   NOT NULL,               -- séries éligibles gérées en configuration (UC8.4, RG1)
  statut_scolaire  ENUM('TITULAIRE_BAC','ELEVE_TERMINALE') NOT NULL,
  PRIMARY KEY (id_candidat),
  UNIQUE KEY uq_candidats_utilisateur (id_utilisateur),
  UNIQUE KEY uq_candidats_identifiant (identifiant),
  KEY idx_candidats_email (email),
  CONSTRAINT fk_candidats_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

CREATE TABLE candidatures (
  id_candidature      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  numero_candidature  VARCHAR(30)   NOT NULL,
  date_creation       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- UTC
  etat_workflow       ENUM('BROUILLON','SOUMIS','EN_VERIFICATION','A_CORRIGER','ELIGIBLE','CONVOQUE',
                           'EVALUE','EN_DELIBERATION','ADMIS','NON_ADMIS','PUBLIE','REJETE')
                      NOT NULL DEFAULT 'BROUILLON',      -- modifié uniquement par le service Workflow
  id_candidat         INT UNSIGNED  NOT NULL,
  id_filiere          INT UNSIGNED  NOT NULL,
  id_session          INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_candidature),
  UNIQUE KEY uq_candidatures_numero (numero_candidature),
  KEY idx_candidatures_candidat_session (id_candidat, id_session),  -- 1 candidature active par candidat et par session : contrôle applicatif
  KEY idx_candidatures_filiere (id_filiere),
  KEY idx_candidatures_session_etat (id_session, etat_workflow),
  CONSTRAINT fk_candidatures_candidat FOREIGN KEY (id_candidat) REFERENCES candidats (id_candidat),
  CONSTRAINT fk_candidatures_filiere  FOREIGN KEY (id_filiere)  REFERENCES filieres (id_filiere),
  CONSTRAINT fk_candidatures_session  FOREIGN KEY (id_session)  REFERENCES sessions_admission (id_session)
) ENGINE=InnoDB;

CREATE TABLE dossiers_candidature (
  id_dossier            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  numero_dossier        VARCHAR(30)   NOT NULL,
  statut_conformite     VARCHAR(30)   NOT NULL DEFAULT 'EN_ATTENTE',
  delai_regularisation  DATETIME      NULL,              -- échéance ouverte par l'état A_CORRIGER (RG2)
  id_candidature        INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_dossier),
  UNIQUE KEY uq_dossiers_candidature_numero (numero_dossier),
  UNIQUE KEY uq_dossiers_candidature_candidature (id_candidature),
  CONSTRAINT fk_dossiers_candidature_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature) ON DELETE CASCADE   -- composition
) ENGINE=InnoDB;

CREATE TABLE pieces_justificatives (
  id_piece              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  type                  VARCHAR(50)   NOT NULL,
  statut_validite       VARCHAR(30)   NOT NULL DEFAULT 'EN_ATTENTE',
  date_verification     DATE          NULL,
  motif_non_conformite  TEXT          NULL,
  id_dossier            INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_piece),
  KEY idx_pieces_justificatives_dossier (id_dossier),
  CONSTRAINT fk_pieces_justificatives_dossier FOREIGN KEY (id_dossier)
    REFERENCES dossiers_candidature (id_dossier) ON DELETE CASCADE   -- composition
) ENGINE=InnoDB;

CREATE TABLE depots (
  id_depot        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  date_depot      DATETIME      NOT NULL,                -- UTC ; comprise dans la fenêtre de la session (contrôle applicatif)
  mode_depot      ENUM('EN_LIGNE','PHYSIQUE') NOT NULL,
  id_candidature  INT UNSIGNED  NOT NULL,
  id_centre       INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_depot),
  UNIQUE KEY uq_depots_candidature (id_candidature),
  KEY idx_depots_centre (id_centre),
  CONSTRAINT fk_depots_candidature FOREIGN KEY (id_candidature) REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_depots_centre      FOREIGN KEY (id_centre)      REFERENCES centres_collecte (id_centre)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Convocation
-- ---------------------------------------------------------------------
CREATE TABLE convocations (
  id_convocation    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  numero_table      VARCHAR(20)   NOT NULL,              -- RG4 : unique, tous centres confondus, non réutilisable
  centre_examen     VARCHAR(150)  NOT NULL,
  salle             VARCHAR(50)   NOT NULL,
  horaire           DATETIME      NOT NULL,              -- UTC
  date_convocation  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  id_dossier        INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_convocation),
  UNIQUE KEY uq_convocations_numero_table (numero_table),
  UNIQUE KEY uq_convocations_dossier (id_dossier),
  CONSTRAINT fk_convocations_dossier FOREIGN KEY (id_dossier) REFERENCES dossiers_candidature (id_dossier)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Délibération, décision, publication
-- ---------------------------------------------------------------------
CREATE TABLE commissions_admission (
  id_commission  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  membres        TEXT          NOT NULL,
  date_seance    DATE          NOT NULL,
  PRIMARY KEY (id_commission)
) ENGINE=InnoDB;

CREATE TABLE deliberations (
  id_deliberation    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  date_deliberation  DATE          NOT NULL,
  statut_cloture     TINYINT(1)    NOT NULL DEFAULT 0,
  proces_verbal      TEXT          NULL,
  seuil_applique     DECIMAL(5,2)  NOT NULL,              -- RG6
  id_commission      INT UNSIGNED  NOT NULL,
  id_session         INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_deliberation),
  KEY idx_deliberations_commission (id_commission),
  KEY idx_deliberations_session (id_session),
  CONSTRAINT fk_deliberations_commission FOREIGN KEY (id_commission) REFERENCES commissions_admission (id_commission),
  CONSTRAINT fk_deliberations_session    FOREIGN KEY (id_session)    REFERENCES sessions_admission (id_session)
) ENGINE=InnoDB;

CREATE TABLE decisions_admission (
  id_decision      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  sens             ENUM('ADMIS','NON_ADMIS','LISTE_ATTENTE') NOT NULL,
  date_decision    DATE          NOT NULL,
  motif            TEXT          NULL,
  id_deliberation  INT UNSIGNED  NOT NULL,
  id_candidature   INT UNSIGNED  NOT NULL,
  PRIMARY KEY (id_decision),
  UNIQUE KEY uq_decisions_admission_candidature (id_candidature),   -- une décision par candidature
  KEY idx_decisions_admission_deliberation (id_deliberation),
  CONSTRAINT fk_decisions_admission_deliberation FOREIGN KEY (id_deliberation) REFERENCES deliberations (id_deliberation),
  CONSTRAINT fk_decisions_admission_candidature  FOREIGN KEY (id_candidature)  REFERENCES candidatures (id_candidature)
) ENGINE=InnoDB;

CREATE TABLE publications_resultats (
  id_publication    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  date_publication  DATETIME      NOT NULL,              -- UTC ; délibération clôturée requise (contrôle applicatif)
  canaux            SET('AFFICHAGE','SITE_WEB','EMAIL','SMS') NOT NULL,
  PRIMARY KEY (id_publication)
) ENGINE=InnoDB;

CREATE TABLE resultats_individuels (
  id_resultat     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  mention         VARCHAR(30)   NULL,
  rang            INT UNSIGNED  NULL,
  id_decision     INT UNSIGNED  NOT NULL,
  id_publication  INT UNSIGNED  NULL,                    -- NULL tant que non publié
  PRIMARY KEY (id_resultat),
  UNIQUE KEY uq_resultats_individuels_decision (id_decision),
  KEY idx_resultats_individuels_publication (id_publication),
  CONSTRAINT fk_resultats_individuels_decision    FOREIGN KEY (id_decision)    REFERENCES decisions_admission (id_decision),
  CONSTRAINT fk_resultats_individuels_publication FOREIGN KEY (id_publication) REFERENCES publications_resultats (id_publication)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Audit (RG8) : écriture seule
-- ---------------------------------------------------------------------
CREATE TABLE journal_audit (
  id_audit         BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  horodatage       DATETIME(3)      NOT NULL DEFAULT CURRENT_TIMESTAMP(3),   -- UTC
  utilisateur      VARCHAR(100)     NOT NULL,
  objet            VARCHAR(150)     NOT NULL,
  action           VARCHAR(80)      NOT NULL,
  ancienne_valeur  TEXT             NULL,
  nouvelle_valeur  TEXT             NULL,
  adresse_ip       VARCHAR(45)      NOT NULL,            -- IPv4 ou IPv6
  resultat         VARCHAR(255)     NOT NULL,
  PRIMARY KEY (id_audit),
  KEY idx_journal_audit_horodatage (horodatage),
  KEY idx_journal_audit_utilisateur (utilisateur),
  KEY idx_journal_audit_objet (objet)
) ENGINE=InnoDB;

CREATE TRIGGER trg_journal_audit_no_update BEFORE UPDATE ON journal_audit
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_audit est en écriture seule';
CREATE TRIGGER trg_journal_audit_no_delete BEFORE DELETE ON journal_audit
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_audit est en écriture seule';

-- Complément recommandé : compte applicatif limité à l'insertion et à la lecture.
-- GRANT SELECT, INSERT ON app_metier.journal_audit TO 'app_metier_user'@'%';
