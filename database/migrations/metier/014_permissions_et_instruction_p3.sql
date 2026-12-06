USE app_metier;

CREATE TABLE IF NOT EXISTS instructions_dossier (
  id_instruction BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_candidature INT UNSIGNED NOT NULL,
  id_utilisateur INT UNSIGNED NULL,
  role_utilisateur VARCHAR(64) NULL,
  type_decision VARCHAR(40) NOT NULL,
  resultat VARCHAR(40) NOT NULL,
  motif TEXT NULL,
  id_piece INT UNSIGNED NULL,
  id_centre_origine INT UNSIGNED NULL,
  id_centre_destination INT UNSIGNED NULL,
  date_decision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_instruction),
  KEY idx_instructions_candidature_date (id_candidature, date_decision),
  KEY idx_instructions_type_date (type_decision, date_decision),
  CONSTRAINT fk_instructions_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_instructions_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur),
  CONSTRAINT fk_instructions_piece FOREIGN KEY (id_piece)
    REFERENCES pieces_justificatives (id_piece),
  CONSTRAINT fk_instructions_centre_origine FOREIGN KEY (id_centre_origine)
    REFERENCES centres_collecte (id_centre),
  CONSTRAINT fk_instructions_centre_destination FOREIGN KEY (id_centre_destination)
    REFERENCES centres_collecte (id_centre)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transferts_candidatures (
  id_transfert BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_candidature INT UNSIGNED NOT NULL,
  id_centre_origine INT UNSIGNED NOT NULL,
  id_centre_destination INT UNSIGNED NOT NULL,
  id_utilisateur INT UNSIGNED NOT NULL,
  motif TEXT NULL,
  date_transfert DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_transfert),
  KEY idx_transferts_candidature_date (id_candidature, date_transfert),
  CONSTRAINT fk_transferts_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_transferts_centre_origine FOREIGN KEY (id_centre_origine)
    REFERENCES centres_collecte (id_centre),
  CONSTRAINT fk_transferts_centre_destination FOREIGN KEY (id_centre_destination)
    REFERENCES centres_collecte (id_centre),
  CONSTRAINT fk_transferts_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

ALTER TABLE pieces_justificatives
  ADD COLUMN id_verificateur INT UNSIGNED NULL AFTER motif_non_conformite,
  ADD COLUMN date_controle DATETIME NULL AFTER id_verificateur,
  ADD INDEX idx_pieces_statut_verification (statut_validite, date_verification);

INSERT IGNORE INTO iam_permissions
  (permission_code, module, libelle, ordre_affichage)
VALUES
  ('p3.dossiers.list', 'VERIFICATION', 'Consulter les dossiers à instruire', 90),
  ('p3.instruction.manage', 'VERIFICATION', 'Contrôler les dossiers et profils', 91),
  ('p3.piece.control', 'VERIFICATION', 'Contrôler la conformité des pièces', 92),
  ('p3.transfer.manage', 'VERIFICATION', 'Transférer des dossiers entre centres', 93);

INSERT IGNORE INTO iam_role_permissions
  (role_code, permission_code)
VALUES
  ('AGENT_ADMINISTRATIF', 'p3.dossiers.list'),
  ('AGENT_ADMINISTRATIF', 'p3.transfer.manage'),
  ('SECRETAIRE_ACADEMIQUE', 'p3.dossiers.list'),
  ('SECRETAIRE_ACADEMIQUE', 'p3.instruction.manage'),
  ('SECRETAIRE_ACADEMIQUE', 'p3.piece.control');
