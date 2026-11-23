
-- ============================================================
-- Migration 002 : Création des tables de double authentification
-- Projet : FST-UCC
-- Base de données : app_metier
-- ============================================================

CREATE TABLE authentifications_2fa (
    id_authentification_2fa INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_utilisateur INT UNSIGNED NOT NULL,
    secret_totp_chiffre TEXT NOT NULL,
    est_active BOOLEAN NOT NULL DEFAULT FALSE,
    date_activation DATETIME NULL,
    derniere_utilisation DATETIME NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id_authentification_2fa),

    UNIQUE KEY uq_authentifications_2fa_utilisateur (id_utilisateur),

    CONSTRAINT fk_authentifications_2fa_utilisateur
        FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateurs_systeme (id_utilisateur)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB;


CREATE TABLE codes_recuperation_2fa (
    id_code_recuperation INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_authentification_2fa INT UNSIGNED NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    date_utilisation DATETIME NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_code_recuperation),

    UNIQUE KEY uq_codes_recuperation_hash (code_hash),

    KEY idx_codes_recuperation_authentification
        (id_authentification_2fa),

    CONSTRAINT fk_codes_recuperation_authentification
        FOREIGN KEY (id_authentification_2fa)
        REFERENCES authentifications_2fa (id_authentification_2fa)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB;
