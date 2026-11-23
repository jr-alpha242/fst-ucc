USE app_metier;

ALTER TABLE candidats
ADD COLUMN sexe ENUM('FEMININ', 'MASCULIN') NULL AFTER prenom,
ADD COLUMN serie_bac_equivalente VARCHAR(50) NULL AFTER serie_bac;
