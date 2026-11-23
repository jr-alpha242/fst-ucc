USE app_metier;

ALTER TABLE journal_audit
  ADD COLUMN id_utilisateur INT UNSIGNED NULL AFTER utilisateur,
  ADD COLUMN role_utilisateur VARCHAR(64) NULL AFTER id_utilisateur,
  ADD COLUMN module VARCHAR(40) NOT NULL DEFAULT 'AUTRE' AFTER objet,
  ADD INDEX idx_journal_audit_user_time (id_utilisateur, horodatage),
  ADD INDEX idx_journal_audit_role_time (role_utilisateur, horodatage),
  ADD INDEX idx_journal_audit_module_time (module, horodatage),
  ADD INDEX idx_journal_audit_action_time (action, horodatage),
  ADD INDEX idx_journal_audit_result_time (resultat(100), horodatage);

DELETE FROM iam_role_permissions
WHERE role_code = 'ADMINISTRATEUR'
  AND permission_code IN (
    'iam.dashboard.security',
    'iam.audit.sensitive_read'
  );
