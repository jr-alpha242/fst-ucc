USE app_metier;

CREATE TABLE IF NOT EXISTS parametres_application (
  id_parametre BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cle_parametre VARCHAR(100) NOT NULL,
  valeur_parametre TEXT NOT NULL,
  libelle VARCHAR(150) NULL,
  PRIMARY KEY (id_parametre),
  UNIQUE KEY uq_parametres_cle (cle_parametre)
) ENGINE=InnoDB;

INSERT IGNORE INTO parametres_application
  (cle_parametre, valeur_parametre, libelle)
VALUES
  ('REGULARISATION_DELAI_JOURS', '15', 'Délai de régularisation en jours'),
  ('NOTE_BAREME_DEFAUT', '20', 'Barème de note par défaut');

CREATE TABLE IF NOT EXISTS series_bac_eligibles (
  id_serie BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(10) NOT NULL,
  libelle VARCHAR(100) NOT NULL,
  eligible TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id_serie),
  UNIQUE KEY uq_series_bac_code (code)
) ENGINE=InnoDB;

INSERT IGNORE INTO series_bac_eligibles
  (code, libelle, eligible)
VALUES
  ('C', 'Série C', 1),
  ('D', 'Série D', 1),
  ('E', 'Série E', 1),
  ('F', 'Série F', 1),
  ('S', 'Série S', 1),
  ('H', 'Série H', 1);

ALTER TABLE notifications_email
  ADD COLUMN cle_evenement VARCHAR(128) NULL AFTER modele,
  ADD COLUMN prochain_retry DATETIME NULL AFTER date_envoi,
  ADD UNIQUE KEY uq_notifications_cle_evenement (cle_evenement);

ALTER TABLE acces_integration
  ADD COLUMN token_hash VARCHAR(255) NULL AFTER secret_hash,
  ADD COLUMN expire_at DATETIME NULL AFTER date_rotation,
  ADD COLUMN revoque_at DATETIME NULL AFTER expire_at;
