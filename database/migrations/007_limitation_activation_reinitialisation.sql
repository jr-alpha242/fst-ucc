USE app_metier;

ALTER TABLE limites_tentatives_authentification
MODIFY COLUMN type_action
ENUM(
    'CONNEXION',
    'VERIFICATION_2FA',
    'RECUPERATION_2FA',
    'ACTIVATION_COMPTE',
    'REINITIALISATION_MDP'
) NOT NULL;
