-- =====================================================================
-- FST-UCC — MPD — Schéma app_evaluation (zone cloisonnée)
-- Migration 001 : création du schéma initial
-- SGBD : MySQL 8 / MariaDB 10.11 — InnoDB, utf8mb4
-- RG5 : AUCUNE clé étrangère, vue ou jointure vers app_metier.
--       id_matiere et session_id sont des références logiques (sans contrainte).
-- =====================================================================


CREATE TABLE copies_examen (
  id_copie         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  numero_anonymat  VARCHAR(30)   NOT NULL,
  date_correction  DATE          NULL,
  id_matiere       INT UNSIGNED  NOT NULL,               -- réf. logique vers app_metier.matieres (sans FK)
  PRIMARY KEY (id_copie),
  UNIQUE KEY uq_copies_examen_numero_anonymat (numero_anonymat),
  KEY idx_copies_examen_matiere (id_matiere)
) ENGINE=InnoDB;

CREATE TABLE resultats_evaluation (
  id_resultat_evaluation  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  note_consolidee         DECIMAL(5,2)  NOT NULL,
  session_id              INT UNSIGNED  NOT NULL,        -- réf. logique vers app_metier.sessions_admission (sans FK)
  PRIMARY KEY (id_resultat_evaluation),
  KEY idx_resultats_evaluation_session (session_id)
) ENGINE=InnoDB;

CREATE TABLE notes (
  id_note                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  valeur                  DECIMAL(5,2)  NOT NULL,
  bareme                  DECIMAL(5,2)  NOT NULL DEFAULT 20.00,
  id_copie                INT UNSIGNED  NOT NULL,
  id_resultat_evaluation  INT UNSIGNED  NULL,            -- NULL tant que non consolidée
  PRIMARY KEY (id_note),
  UNIQUE KEY uq_notes_copie (id_copie),
  KEY idx_notes_resultat_evaluation (id_resultat_evaluation),
  CONSTRAINT fk_notes_copie FOREIGN KEY (id_copie)
    REFERENCES copies_examen (id_copie),
  CONSTRAINT fk_notes_resultat_evaluation FOREIGN KEY (id_resultat_evaluation)
    REFERENCES resultats_evaluation (id_resultat_evaluation),
  CONSTRAINT ck_notes_bornes CHECK (valeur >= 0 AND valeur <= bareme)   -- note dans les bornes du barème
) ENGINE=InnoDB;

-- Table de correspondance d'anonymat : contenu chiffré par l'application
-- (ex. AES_ENCRYPT), lisible uniquement à la levée d'anonymat (opération unique, tracée).
CREATE TABLE correspondance_anonymat (
  id_correspondance        INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  id_convocation_chiffre   VARBINARY(255)  NOT NULL,
  numero_anonymat_chiffre  VARBINARY(255)  NOT NULL,
  PRIMARY KEY (id_correspondance)
) ENGINE=InnoDB;
