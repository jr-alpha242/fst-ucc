
USE app_metier;

-- Un compte utilisateur ne peut pas partager son adresse e-mail
-- avec un autre compte. MySQL autorise plusieurs valeurs NULL.
ALTER TABLE utilisateurs_systeme
ADD UNIQUE KEY uq_utilisateurs_email (email);

-- Un candidat ne peut pas partager son adresse e-mail
-- avec un autre candidat.
ALTER TABLE candidats
ADD UNIQUE KEY uq_candidats_email (email);
