
-- Migration 005 : Gestion de l'invalidation des jetons
USE app_metier;

ALTER TABLE jetons_compte
ADD COLUMN date_invalidation DATETIME DEFAULT NULL
AFTER date_utilisation;

CREATE INDEX idx_jetons_invalidation
ON jetons_compte (date_invalidation);
