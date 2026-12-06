USE app_metier;

CREATE TABLE IF NOT EXISTS salles_examen (
  id_salle INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_session INT UNSIGNED NOT NULL,
  code VARCHAR(30) NOT NULL,
  libelle VARCHAR(150) NOT NULL,
  localisation VARCHAR(200) NULL,
  capacite INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id_salle),
  UNIQUE KEY uq_salles_examen_session_code (id_session, code),
  KEY idx_salles_examen_session (id_session),
  CONSTRAINT fk_salles_examen_session FOREIGN KEY (id_session)
    REFERENCES sessions_admission (id_session)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS affectations_salle (
  id_affectation BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_candidature INT UNSIGNED NOT NULL,
  id_salle INT UNSIGNED NOT NULL,
  numero_table VARCHAR(30) NOT NULL,
  horaire DATETIME NULL,
  statut VARCHAR(30) NOT NULL DEFAULT 'PROVISOIRE',
  id_utilisateur INT UNSIGNED NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_affectation),
  UNIQUE KEY uq_affectations_candidature (id_candidature),
  UNIQUE KEY uq_affectations_numero_table (numero_table),
  KEY idx_affectations_salle (id_salle),
  CONSTRAINT fk_affectations_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_affectations_salle FOREIGN KEY (id_salle)
    REFERENCES salles_examen (id_salle),
  CONSTRAINT fk_affectations_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

ALTER TABLE convocations
  ADD COLUMN chemin_document VARCHAR(500) NULL,
  ADD COLUMN statut VARCHAR(30) NOT NULL DEFAULT 'GENERE';

INSERT IGNORE INTO iam_permissions
  (permission_code, module, libelle, ordre_affichage)
VALUES
  ('p4.convocation.manage', 'CONVOCATION', 'Gérer les convocations', 100),
  ('p4.convocation.read', 'CONVOCATION', 'Consulter sa convocation', 101),
  ('p4.table.assign', 'CONVOCATION', 'Attribuer les numéros de table', 102);

INSERT IGNORE INTO iam_role_permissions
  (role_code, permission_code)
VALUES
  ('SECRETAIRE_ACADEMIQUE', 'p4.convocation.manage'),
  ('SECRETAIRE_ACADEMIQUE', 'p4.table.assign'),
  ('CANDIDAT', 'p4.convocation.read');
