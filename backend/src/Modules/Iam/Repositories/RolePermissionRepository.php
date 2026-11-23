<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Repositories;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class RolePermissionRepository
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function listMatrix(): array
    {
        $roles = $this->database->query(
            'SELECT role_code, libelle FROM iam_roles ORDER BY ordre_affichage'
        )->fetchAll(PDO::FETCH_ASSOC);
        $permissions = $this->database->query(
            'SELECT permission_code, module, libelle
             FROM iam_permissions ORDER BY ordre_affichage'
        )->fetchAll(PDO::FETCH_ASSOC);
        $assignments = $this->database->query(
            'SELECT role_code, permission_code FROM iam_role_permissions'
        )->fetchAll(PDO::FETCH_ASSOC);

        $assigned = [];
        foreach ($assignments as $assignment) {
            $assigned[$assignment['role_code']][] = $assignment['permission_code'];
        }

        foreach ($roles as &$role) {
            $role['permissions'] = $assigned[$role['role_code']] ?? [];
        }
        unset($role);

        return [
            'roles' => $roles,
            'permissions' => $permissions
        ];
    }

    public function listUserRoles(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT r.role_code, r.libelle, ur.est_principal
             FROM iam_user_roles ur
             INNER JOIN iam_roles r ON r.role_code = ur.role_code
             WHERE ur.id_utilisateur = :user_id
             ORDER BY ur.est_principal DESC, r.ordre_affichage'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hasPermission(int $userId, string $permissionCode): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1
             FROM iam_user_roles ur
             INNER JOIN iam_role_permissions rp ON rp.role_code = ur.role_code
             WHERE ur.id_utilisateur = :user_id
               AND rp.permission_code = :permission_code
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $userId,
            'permission_code' => $permissionCode
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function permissionsForUser(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT DISTINCT rp.permission_code
             FROM iam_user_roles ur
             INNER JOIN iam_role_permissions rp ON rp.role_code = ur.role_code
             WHERE ur.id_utilisateur = :user_id
             ORDER BY rp.permission_code'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function permissionsForRole(string $roleCode): array
    {
        $statement = $this->database->prepare(
            'SELECT permission_code
             FROM iam_role_permissions
             WHERE role_code = :role_code
             ORDER BY permission_code'
        );
        $statement->execute(['role_code' => $roleCode]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function roleExists(string $roleCode): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1 FROM iam_roles WHERE role_code = :role_code'
        );
        $statement->execute(['role_code' => $roleCode]);

        return $statement->fetchColumn() !== false;
    }

    public function permissionCodesExist(array $permissionCodes): bool
    {
        if ($permissionCodes === []) {
            return true;
        }

        $placeholders = [];
        $parameters = [];
        foreach (array_values($permissionCodes) as $index => $code) {
            $key = 'permission_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $code;
        }

        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM iam_permissions
             WHERE permission_code IN (' . implode(', ', $placeholders) . ')'
        );
        $statement->execute($parameters);

        return (int) $statement->fetchColumn() === count($permissionCodes);
    }

    public function replaceRolePermissions(
        string $roleCode,
        array $permissionCodes
    ): void {
        if (!$this->roleExists($roleCode)) {
            throw new InvalidArgumentException('Le rôle demandé est introuvable.');
        }

        if (!$this->permissionCodesExist($permissionCodes)) {
            throw new InvalidArgumentException(
                'Une ou plusieurs permissions sont inconnues.'
            );
        }

        $delete = $this->database->prepare(
            'DELETE FROM iam_role_permissions WHERE role_code = :role_code'
        );
        $delete->execute(['role_code' => $roleCode]);

        $insert = $this->database->prepare(
            'INSERT INTO iam_role_permissions (role_code, permission_code)
             VALUES (:role_code, :permission_code)'
        );
        foreach ($permissionCodes as $permissionCode) {
            $insert->execute([
                'role_code' => $roleCode,
                'permission_code' => $permissionCode
            ]);
        }
    }

    public function replaceUserRoles(
        int $userId,
        array $roleCodes,
        string $primaryRole
    ): void {
        if ($userId <= 0 || !in_array($primaryRole, $roleCodes, true)) {
            throw new InvalidArgumentException(
                'Le compte et son rôle principal doivent être renseignés.'
            );
        }

        foreach ($roleCodes as $roleCode) {
            if (!$this->roleExists($roleCode)) {
                throw new InvalidArgumentException('Un rôle sélectionné est inconnu.');
            }
        }

        $userExists = $this->database->prepare(
            'SELECT 1 FROM utilisateurs_systeme WHERE id_utilisateur = :user_id'
        );
        $userExists->execute(['user_id' => $userId]);
        if ($userExists->fetchColumn() === false) {
            throw new InvalidArgumentException('Le compte demandé est introuvable.');
        }

        $delete = $this->database->prepare(
            'DELETE FROM iam_user_roles WHERE id_utilisateur = :user_id'
        );
        $delete->execute(['user_id' => $userId]);

        $insert = $this->database->prepare(
            'INSERT INTO iam_user_roles
                (id_utilisateur, role_code, est_principal)
             VALUES (:user_id, :role_code, :is_primary)'
        );
        foreach (array_values(array_unique($roleCodes)) as $roleCode) {
            $insert->execute([
                'user_id' => $userId,
                'role_code' => $roleCode,
                'is_primary' => $roleCode === $primaryRole ? 1 : 0
            ]);
        }

        $update = $this->database->prepare(
            'UPDATE utilisateurs_systeme
             SET role = :role_code, auth_version = auth_version + 1
             WHERE id_utilisateur = :user_id AND role <> :candidate_role'
        );
        $update->execute([
            'role_code' => $primaryRole,
            'user_id' => $userId,
            'candidate_role' => 'CANDIDAT'
        ]);

        if ($update->rowCount() !== 1) {
            throw new RuntimeException(
                'Le rôle principal du compte n’a pas pu être mis à jour.'
            );
        }
    }

    public function setPrimaryRole(int $userId, string $primaryRole): void
    {
        if ($userId <= 0 || !$this->roleExists($primaryRole)) {
            throw new InvalidArgumentException('Le rôle principal est invalide.');
        }

        $clear = $this->database->prepare(
            'UPDATE iam_user_roles SET est_principal = 0
             WHERE id_utilisateur = :user_id'
        );
        $clear->execute(['user_id' => $userId]);

        $assign = $this->database->prepare(
            'INSERT INTO iam_user_roles (id_utilisateur, role_code, est_principal)
             VALUES (:user_id, :role_code, 1)
             ON DUPLICATE KEY UPDATE est_principal = 1'
        );
        $assign->execute([
            'user_id' => $userId,
            'role_code' => $primaryRole
        ]);

        $update = $this->database->prepare(
            'UPDATE utilisateurs_systeme
             SET role = :role_code, auth_version = auth_version + 1
             WHERE id_utilisateur = :user_id AND role <> :candidate_role'
        );
        $update->execute([
            'role_code' => $primaryRole,
            'user_id' => $userId,
            'candidate_role' => 'CANDIDAT'
        ]);

        if ($update->rowCount() !== 1) {
            throw new RuntimeException(
                'Le rôle principal du compte n’a pas pu être mis à jour.'
            );
        }
    }
}
