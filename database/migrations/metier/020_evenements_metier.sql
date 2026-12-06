USE app_metier;

CREATE TABLE IF NOT EXISTS evenements_metier (
  id_evenement BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_candidature INT UNSIGNED NOT NULL,
  id_utilisateur INT UNSIGNED NULL,
  code_evenement VARCHAR(100) NOT NULL,
  donnees JSON NOT NULL,
  date_emission DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_evenement),
  KEY idx_evenements_candidature_date (id_candidature, date_emission),
  KEY idx_evenements_code_date (code_evenement, date_emission),
  CONSTRAINT fk_evenements_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_evenements_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;
