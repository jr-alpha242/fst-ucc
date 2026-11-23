USE app_metier;

CREATE TABLE iam_roles (
  role_code VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  libelle VARCHAR(120) NOT NULL,
  ordre_affichage SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE iam_permissions (
  permission_code VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  module VARCHAR(40) NOT NULL,
  libelle VARCHAR(160) NOT NULL,
  ordre_affichage SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (permission_code),
  KEY idx_iam_permissions_module (module, ordre_affichage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE iam_role_permissions (
  role_code VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  permission_code VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (role_code, permission_code),
  CONSTRAINT fk_iam_role_permissions_role FOREIGN KEY (role_code)
    REFERENCES iam_roles (role_code) ON DELETE CASCADE,
  CONSTRAINT fk_iam_role_permissions_permission FOREIGN KEY (permission_code)
    REFERENCES iam_permissions (permission_code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE iam_user_roles (
  id_utilisateur INT UNSIGNED NOT NULL,
  role_code VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  est_principal TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id_utilisateur, role_code),
  KEY idx_iam_user_roles_role (role_code, id_utilisateur),
  CONSTRAINT fk_iam_user_roles_user FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs_systeme (id_utilisateur) ON DELETE CASCADE,
  CONSTRAINT fk_iam_user_roles_role FOREIGN KEY (role_code)
    REFERENCES iam_roles (role_code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO iam_roles (role_code, libelle, ordre_affichage) VALUES
  ('CANDIDAT', 'Candidat', 10),
  ('AGENT_CENTRE', 'Agent de centre', 20),
  ('AGENT_ADMINISTRATIF', 'Agent administratif', 30),
  ('SECRETAIRE_ACADEMIQUE', 'Secrétaire académique', 40),
  ('CORRECTEUR', 'Correcteur', 50),
  ('MEMBRE_COMMISSION', 'Membre de commission', 60),
  ('RESPONSABLE_FACULTE', 'Responsable de faculté', 70),
  ('ADMINISTRATEUR', 'Administrateur', 80),
  ('DSI', 'Direction des systèmes d’information', 90);

INSERT INTO iam_permissions
  (permission_code, module, libelle, ordre_affichage) VALUES
  ('iam.accounts.manage', 'IAM', 'Gérer les comptes du personnel', 10),
  ('iam.roles.manage', 'IAM', 'Gérer les rôles et habilitations', 20),
  ('iam.dashboard.admin', 'IAM', 'Consulter le tableau de bord administrateur', 30),
  ('iam.dashboard.security', 'IAM', 'Consulter le tableau de bord sécurité', 40),
  ('iam.audit.read', 'AUDIT', 'Consulter le journal d’audit', 50),
  ('iam.audit.sensitive_read', 'AUDIT', 'Consulter les accès aux données sensibles', 60);

INSERT INTO iam_user_roles (id_utilisateur, role_code, est_principal)
SELECT id_utilisateur, role, 1
FROM utilisateurs_systeme;

INSERT INTO iam_role_permissions (role_code, permission_code) VALUES
  ('ADMINISTRATEUR', 'iam.accounts.manage'),
  ('ADMINISTRATEUR', 'iam.roles.manage'),
  ('ADMINISTRATEUR', 'iam.dashboard.admin'),
  ('ADMINISTRATEUR', 'iam.dashboard.security'),
  ('ADMINISTRATEUR', 'iam.audit.read'),
  ('ADMINISTRATEUR', 'iam.audit.sensitive_read'),
  ('DSI', 'iam.dashboard.security'),
  ('DSI', 'iam.audit.read'),
  ('DSI', 'iam.audit.sensitive_read'),
  ('RESPONSABLE_FACULTE', 'iam.audit.read');
