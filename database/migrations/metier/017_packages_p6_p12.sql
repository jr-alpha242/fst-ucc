USE app_metier;

CREATE TABLE IF NOT EXISTS arbitrages_deliberation (
  id_arbitrage BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_deliberation INT UNSIGNED NOT NULL,
  id_candidature INT UNSIGNED NOT NULL,
  ancien_sens VARCHAR(30) NOT NULL,
  nouveau_sens VARCHAR(30) NOT NULL,
  motif TEXT NOT NULL,
  id_utilisateur INT UNSIGNED NOT NULL,
  date_arbitrage DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_arbitrage),
  KEY idx_arbitrages_deliberation (id_deliberation, date_arbitrage),
  CONSTRAINT fk_arbitrages_deliberation FOREIGN KEY (id_deliberation)
    REFERENCES deliberations (id_deliberation),
  CONSTRAINT fk_arbitrages_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_arbitrages_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clotures_deliberation (
  id_cloture BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_session INT UNSIGNED NOT NULL,
  id_deliberation INT UNSIGNED NOT NULL,
  id_utilisateur INT UNSIGNED NOT NULL,
  date_cloture DATETIME NOT NULL,
  statut VARCHAR(30) NOT NULL DEFAULT 'CLOTUREE',
  PRIMARY KEY (id_cloture),
  UNIQUE KEY uq_clotures_session (id_session),
  CONSTRAINT fk_clotures_session FOREIGN KEY (id_session)
    REFERENCES sessions_admission (id_session),
  CONSTRAINT fk_clotures_deliberation FOREIGN KEY (id_deliberation)
    REFERENCES deliberations (id_deliberation),
  CONSTRAINT fk_clotures_utilisateur FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clefs_anonymat_session (
  id_clef BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_session INT UNSIGNED NOT NULL,
  clef_chiffree VARBINARY(4096) NOT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_clef),
  UNIQUE KEY uq_clefs_session (id_session),
  CONSTRAINT fk_clefs_session FOREIGN KEY (id_session)
    REFERENCES sessions_admission (id_session)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS publications_session (
  id_publication_session BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_session INT UNSIGNED NOT NULL,
  date_programmee DATETIME NULL,
  date_publication DATETIME NULL,
  statut VARCHAR(30) NOT NULL DEFAULT 'BROUILLON',
  id_utilisateur INT UNSIGNED NULL,
  PRIMARY KEY (id_publication_session),
  UNIQUE KEY uq_publications_session (id_session),
  KEY idx_publications_statut_date (statut, date_publication),
  CONSTRAINT fk_publications_session FOREIGN KEY (id_session)
    REFERENCES sessions_admission (id_session),
  CONSTRAINT fk_publications_session_user FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS historique_etats_candidature (
  id_historique BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_candidature INT UNSIGNED NOT NULL,
  ancien_etat VARCHAR(30) NULL,
  nouvel_etat VARCHAR(30) NOT NULL,
  id_utilisateur INT UNSIGNED NULL,
  motif TEXT NULL,
  date_transition DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_historique),
  KEY idx_historique_candidature_date (id_candidature, date_transition),
  CONSTRAINT fk_historique_candidature FOREIGN KEY (id_candidature)
    REFERENCES candidatures (id_candidature),
  CONSTRAINT fk_historique_candidature_user FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications_email (
  id_notification BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  destinataire VARCHAR(150) NOT NULL,
  type_notification VARCHAR(80) NOT NULL,
  modele VARCHAR(80) NULL,
  objet VARCHAR(255) NOT NULL,
  corps TEXT NOT NULL,
  statut VARCHAR(30) NOT NULL DEFAULT 'EN_ATTENTE',
  tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0,
  erreur TEXT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_envoi DATETIME NULL,
  PRIMARY KEY (id_notification),
  KEY idx_notifications_statut_date (statut, date_creation),
  KEY idx_notifications_destinataire (destinataire)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS modeles_notification (
  id_modele BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(80) NOT NULL,
  libelle VARCHAR(150) NOT NULL,
  objet VARCHAR(255) NOT NULL,
  contenu TEXT NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id_modele),
  UNIQUE KEY uq_modeles_notification_code (code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS acces_integration (
  id_acces BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifiant VARCHAR(150) NOT NULL,
  secret_hash VARCHAR(255) NOT NULL,
  systeme VARCHAR(150) NOT NULL,
  permissions TEXT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_rotation DATETIME NULL,
  PRIMARY KEY (id_acces),
  UNIQUE KEY uq_acces_integration_identifiant (identifiant)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS utilisations_integration (
  id_utilisation BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_acces BIGINT UNSIGNED NOT NULL,
  adresse_ip VARCHAR(45) NULL,
  endpoint VARCHAR(255) NOT NULL,
  resultat VARCHAR(30) NOT NULL,
  date_utilisation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_utilisation),
  KEY idx_utilisations_acces_date (id_acces, date_utilisation),
  CONSTRAINT fk_utilisations_acces FOREIGN KEY (id_acces)
    REFERENCES acces_integration (id_acces)
) ENGINE=InnoDB;

INSERT IGNORE INTO iam_permissions
  (permission_code, module, libelle, ordre_affichage)
VALUES
  ('p6.deliberation.manage', 'DELIBERATION', 'Gérer les délibérations', 120),
  ('p6.deliberation.close', 'DELIBERATION', 'Clôturer une délibération', 121),
  ('p7.publication.manage', 'PUBLICATION', 'Gérer les publications', 130),
  ('p7.result.read', 'PUBLICATION', 'Consulter son résultat', 131),
  ('p8.param.manage', 'PARAMETRAGE', 'Gérer les paramètres et référentiels', 140),
  ('p9.workflow.manage', 'WORKFLOW', 'Administrer le workflow', 150),
  ('p10.audit.search', 'AUDIT', 'Rechercher dans le journal', 160),
  ('p10.audit.export', 'AUDIT', 'Exporter le journal', 161),
  ('p11.notification.manage', 'NOTIFICATION', 'Gérer les notifications', 170),
  ('p12.integration.manage', 'INTEROPERABILITE', 'Administrer les intégrations', 180),
  ('p12.results.read', 'INTEROPERABILITE', 'Lire les résultats publiés', 181);

INSERT IGNORE INTO iam_role_permissions
  (role_code, permission_code)
VALUES
  ('MEMBRE_COMMISSION', 'p6.deliberation.manage'),
  ('MEMBRE_COMMISSION', 'p6.deliberation.close'),
  ('RESPONSABLE_FACULTE', 'p6.deliberation.close'),
  ('RESPONSABLE_FACULTE', 'p7.publication.manage'),
  ('CANDIDAT', 'p7.result.read'),
  ('RESPONSABLE_FACULTE', 'p8.param.manage'),
  ('ADMINISTRATEUR', 'p9.workflow.manage'),
  ('DSI', 'p10.audit.search'),
  ('DSI', 'p10.audit.export'),
  ('ADMINISTRATEUR', 'p11.notification.manage'),
  ('DSI', 'p12.integration.manage');
