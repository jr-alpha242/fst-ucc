USE app_metier;

ALTER TABLE utilisateurs_systeme
ADD COLUMN auth_version INT UNSIGNED NOT NULL DEFAULT 0
AFTER statut_compte;

