USE app_metier;

INSERT IGNORE INTO iam_permissions
  (permission_code, module, libelle, ordre_affichage)
VALUES
  ('p2.candidature.create', 'CANDIDATURE', 'Créer une candidature', 70),
  ('p2.candidature.submit', 'CANDIDATURE', 'Soumettre une candidature', 71),
  ('p2.candidature.read', 'CANDIDATURE', 'Consulter ses candidatures', 72),
  ('p2.candidature.piece', 'CANDIDATURE', 'Déposer ou remplacer une pièce justificative', 73),
  ('p2.agent_center.dashboard', 'CANDIDATURE', 'Consulter le tableau de bord du centre', 80),
  ('p2.agent_center.manage', 'CANDIDATURE', 'Gérer les dépôts physiques du centre', 81);

INSERT IGNORE INTO iam_role_permissions
  (role_code, permission_code)
VALUES
  ('CANDIDAT', 'p2.candidature.create'),
  ('CANDIDAT', 'p2.candidature.submit'),
  ('CANDIDAT', 'p2.candidature.read'),
  ('CANDIDAT', 'p2.candidature.piece'),
  ('AGENT_CENTRE', 'p2.agent_center.dashboard'),
  ('AGENT_CENTRE', 'p2.agent_center.manage');
