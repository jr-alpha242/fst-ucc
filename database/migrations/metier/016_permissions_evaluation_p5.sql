USE app_metier;

INSERT IGNORE INTO iam_permissions
  (permission_code, module, libelle, ordre_affichage)
VALUES
  ('p5.anonymat.manage', 'EVALUATION', 'Générer les numéros d’anonymat', 110),
  ('p5.copies.correct', 'EVALUATION', 'Consulter et corriger les copies anonymisées', 111),
  ('p5.notes.manage', 'EVALUATION', 'Saisir les notes anonymisées', 112),
  ('p5.results.control', 'EVALUATION', 'Contrôler les résultats d’évaluation', 113),
  ('p5.results.consolidate', 'EVALUATION', 'Consolider les résultats d’évaluation', 114);

INSERT IGNORE INTO iam_role_permissions
  (role_code, permission_code)
VALUES
  ('SECRETAIRE_ACADEMIQUE', 'p5.anonymat.manage'),
  ('SECRETAIRE_ACADEMIQUE', 'p5.results.control'),
  ('SECRETAIRE_ACADEMIQUE', 'p5.results.consolidate'),
  ('CORRECTEUR', 'p5.copies.correct'),
  ('CORRECTEUR', 'p5.notes.manage');
