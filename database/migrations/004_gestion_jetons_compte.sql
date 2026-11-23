
-- Migration 004 : Gestion de l'activation et de la réinitialisation des comptes

USE app_metier;

-- 1. Ajouter le statut d'attente d'activation
ALTER TABLE utilisateurs_systeme
MODIFY COLUMN statut_compte
ENUM(
    'EN_ATTENTE_ACTIVATION',
    'ACTIF',
    'SUSPENDU',
    'DESACTIVE'
)
NOT NULL DEFAULT 'EN_ATTENTE_ACTIVATION';

-- 2. Créer la table des jetons
CREATE TABLE jetons_compte (
    id_jeton INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_utilisateur INT UNSIGNED NOT NULL,
    type_jeton ENUM(
        'ACTIVATION',
        'REINITIALISATION_MDP'
    ) NOT NULL,
    empreinte_jeton CHAR(64) NOT NULL,
    date_expiration DATETIME NOT NULL,
    date_utilisation DATETIME DEFAULT NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_jetons_empreinte (empreinte_jeton),
    INDEX idx_jetons_utilisateur_type (id_utilisateur, type_jeton),
    INDEX idx_jetons_expiration (date_expiration),

    CONSTRAINT fk_jetons_utilisateur
        FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateurs_systeme(id_utilisateur)
        ON DELETE CASCADE
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
