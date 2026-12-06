USE app_evaluation;

ALTER TABLE copies_examen
  ADD COLUMN id_copie_source INT UNSIGNED NULL AFTER id_copie,
  ADD COLUMN id_correcteur INT UNSIGNED NULL AFTER id_matiere,
  ADD COLUMN statut_correction VARCHAR(30) NOT NULL DEFAULT 'A_CORRIGER',
  ADD COLUMN date_assignment DATETIME NULL,
  ADD COLUMN date_derniere_modification DATETIME NULL,
  ADD UNIQUE KEY uq_copies_source_matiere (id_copie_source, id_matiere);

ALTER TABLE correspondance_anonymat
  ADD COLUMN id_convocation INT UNSIGNED NULL AFTER id_correspondance,
  ADD COLUMN id_dossier INT UNSIGNED NULL AFTER id_convocation,
  ADD COLUMN date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD UNIQUE KEY uq_correspondance_dossier (id_dossier);

CREATE TABLE IF NOT EXISTS historique_notes (
  id_historique BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_copie INT UNSIGNED NOT NULL,
  id_correcteur INT UNSIGNED NULL,
  ancienne_valeur DECIMAL(5,2) NULL,
  nouvelle_valeur DECIMAL(5,2) NOT NULL,
  bareme DECIMAL(5,2) NOT NULL,
  date_saisie DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_historique),
  KEY idx_historique_copie_date (id_copie, date_saisie),
  CONSTRAINT fk_historique_note_copie FOREIGN KEY (id_copie)
    REFERENCES copies_examen (id_copie)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS consolidation_evaluation (
  id_consolidation BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id INT UNSIGNED NOT NULL,
  id_utilisateur INT UNSIGNED NULL,
  statut VARCHAR(30) NOT NULL,
  nombre_copies INT UNSIGNED NOT NULL DEFAULT 0,
  nombre_notes INT UNSIGNED NOT NULL DEFAULT 0,
  date_consolidation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_consolidation),
  UNIQUE KEY uq_consolidation_session (session_id),
  KEY idx_consolidation_session_date (session_id, date_consolidation)
) ENGINE=InnoDB;

