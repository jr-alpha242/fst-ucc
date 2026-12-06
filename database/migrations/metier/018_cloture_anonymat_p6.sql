USE app_metier;

SET @add_anonymat_leve = (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE clotures_deliberation ADD COLUMN anonymat_leve TINYINT(1) NOT NULL DEFAULT 0 AFTER statut',
    'SELECT 1'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'app_metier'
    AND TABLE_NAME = 'clotures_deliberation'
    AND COLUMN_NAME = 'anonymat_leve'
);
PREPARE add_anonymat_leve FROM @add_anonymat_leve;
EXECUTE add_anonymat_leve;
DEALLOCATE PREPARE add_anonymat_leve;

SET @add_date_levee = (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE clotures_deliberation ADD COLUMN date_levee_anonymat DATETIME NULL AFTER anonymat_leve',
    'SELECT 1'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'app_metier'
    AND TABLE_NAME = 'clotures_deliberation'
    AND COLUMN_NAME = 'date_levee_anonymat'
);
PREPARE add_date_levee FROM @add_date_levee;
EXECUTE add_date_levee;
DEALLOCATE PREPARE add_date_levee;

SET @add_nombre_levees = (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE clotures_deliberation ADD COLUMN nombre_correspondances_levees INT UNSIGNED NOT NULL DEFAULT 0 AFTER date_levee_anonymat',
    'SELECT 1'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'app_metier'
    AND TABLE_NAME = 'clotures_deliberation'
    AND COLUMN_NAME = 'nombre_correspondances_levees'
);
PREPARE add_nombre_levees FROM @add_nombre_levees;
EXECUTE add_nombre_levees;
DEALLOCATE PREPARE add_nombre_levees;

CREATE TABLE IF NOT EXISTS levee_anonymat_session (
  id_levee BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_session INT UNSIGNED NOT NULL,
  id_candidature INT UNSIGNED NOT NULL,
  id_dossier INT UNSIGNED NOT NULL,
  numero_anonymat VARCHAR(30) NOT NULL,
  id_utilisateur INT UNSIGNED NOT NULL,
  date_levee DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_levee),
  UNIQUE KEY uq_levee_session_candidature (id_session, id_candidature),
  UNIQUE KEY uq_levee_session_anonymat (id_session, numero_anonymat),
  CONSTRAINT fk_levee_session FOREIGN KEY (id_session)
    REFERENCES sessions_admission (id_session),
  CONSTRAINT fk_levee_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_levee_dossier FOREIGN KEY (id_dossier)
    REFERENCES dossiers_candidature (id_dossier),
  CONSTRAINT fk_levee_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;
