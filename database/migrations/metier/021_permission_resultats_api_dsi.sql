USE app_metier;

INSERT IGNORE INTO iam_role_permissions
  (role_code, permission_code)
VALUES
  ('DSI', 'p12.results.read');
