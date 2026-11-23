
-- ============================================================
-- Migration 003 : Limitation des tentatives d'authentification
-- Projet : FST-UCC
-- Base de donnees : app_metier
-- ============================================================

CREATE TABLE limites_tentatives_authentification (
    id_limite INT UNSIGNED NOT NULL AUTO_INCREMENT,
    type_action ENUM(
        'CONNEXION',
        'VERIFICATION_2FA',
        'RECUPERATION_2FA'
    ) NOT NULL,
    type_cible ENUM(
        'IDENTIFIANT',
        'ADRESSE_IP',
        'UTILISATEUR'
    ) NOT NULL,
    empreinte_cible CHAR(64) NOT NULL,
    nombre_echecs SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    debut_fenetre DATETIME NOT NULL,
    derniere_tentative DATETIME NOT NULL,
    bloque_jusqua DATETIME NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id_limite),

    UNIQUE KEY uq_limites_action_cible (
        type_action,
        type_cible,
        empreinte_cible
    ),

    KEY idx_limites_blocage (bloque_jusqua),
    KEY idx_limites_derniere_tentative (derniere_tentative)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
