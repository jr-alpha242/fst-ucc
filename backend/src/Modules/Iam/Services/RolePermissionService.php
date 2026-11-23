<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Iam\Models\Role;
use FstUcc\Backend\Modules\Iam\Repositories\RolePermissionRepository;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class RolePermissionService
{
    public function __construct(
        private readonly PDO $database,
        private readonly RolePermissionRepository $repository,
        private readonly UserRepository $users,
        private readonly AuditService $audit
    ) {
    }

    public function matrix(): array
    {
        return $this->repository->listMatrix();
    }

    public function userRoles(int $userId): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Identifiant de compte invalide.');
        }

        return $this->repository->listUserRoles($userId);
    }

    public function setRolePermissions(
        int $actorId,
        string $roleCode,
        array $permissionCodes
    ): void {
        $roleCode = strtoupper(trim($roleCode));
        $permissionCodes = array_values(array_unique(array_filter(
            $permissionCodes,
            static fn(mixed $code): bool => is_string($code) && $code !== ''
        )));

        if (!$this->repository->roleExists($roleCode)) {
            throw new InvalidArgumentException('Le rôle demandé est introuvable.');
        }

        if ($roleCode === Role::ADMINISTRATEUR) {
            foreach ([
                'iam.accounts.manage',
                'iam.roles.manage',
                'iam.dashboard.admin'
            ] as $required) {
                if (!in_array($required, $permissionCodes, true)) {
                    throw new InvalidArgumentException(
                        'Les permissions indispensables de l’administrateur ne peuvent pas être retirées.'
                    );
                }
            }
        }

        if ($roleCode === Role::DSI) {
            foreach (['iam.dashboard.security', 'iam.audit.read', 'iam.audit.sensitive_read'] as $required) {
                if (!in_array($required, $permissionCodes, true)) {
                    throw new InvalidArgumentException(
                        'Les accès de sécurité indispensables à la DSI ne peuvent pas être retirés.'
                    );
                }
            }
        }

        $oldPermissions = $this->repository->permissionsForRole($roleCode);
        $permissionCodes = array_values(array_unique($permissionCodes));

        $this->database->beginTransaction();
        try {
            $this->repository->replaceRolePermissions($roleCode, $permissionCodes);
            $this->audit->record(
                $actorId,
                'HABILITATION_ROLE',
                'MODIFICATION',
                ['role' => $roleCode, 'permissions' => $oldPermissions],
                ['role' => $roleCode, 'permissions' => $permissionCodes],
                'Permissions du rôle mises à jour.'
            );
            $this->database->commit();
        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    public function setUserRoles(
        int $actorId,
        int $userId,
        array $roleCodes,
        string $primaryRole
    ): void {
        if ($userId === $actorId) {
            throw new RuntimeException(
                'Vous ne pouvez pas modifier vos propres rôles.',
                403
            );
        }

        $user = $this->users->findById($userId);
        if ($user === null || $user->getRole() === Role::CANDIDAT) {
            throw new InvalidArgumentException(
                'Seuls les comptes du personnel peuvent recevoir ces rôles.'
            );
        }

        $roleCodes = array_values(array_unique(array_map(
            static fn(mixed $code): string => is_string($code)
                ? strtoupper(trim($code))
                : '',
            $roleCodes
        )));
        $roleCodes = array_values(array_filter($roleCodes));
        $primaryRole = strtoupper(trim($primaryRole));

        if ($roleCodes === [] || in_array(Role::CANDIDAT, $roleCodes, true)) {
            throw new InvalidArgumentException(
                'Sélectionnez au moins un rôle du personnel.'
            );
        }

        $oldUserRoles = $this->repository->listUserRoles($userId);
        $oldRoleCodes = array_column($oldUserRoles, 'role_code');
        if (
            in_array(Role::ADMINISTRATEUR, $oldRoleCodes, true)
            && !in_array(Role::ADMINISTRATEUR, $roleCodes, true)
            && $user->getStatutCompte() === 'ACTIF'
            && $this->countActiveAdministrators() <= 1
        ) {
            throw new RuntimeException(
                'Impossible de retirer le rôle au dernier administrateur actif.',
                403
            );
        }

        $this->database->beginTransaction();
        try {
            $this->repository->replaceUserRoles(
                $userId,
                $roleCodes,
                $primaryRole
            );
            $this->audit->record(
                $actorId,
                'AFFECTATION_ROLE',
                'MODIFICATION',
                ['id_utilisateur' => $userId, 'roles' => $oldRoleCodes],
                [
                    'id_utilisateur' => $userId,
                    'roles' => $roleCodes,
                    'role_principal' => $primaryRole
                ],
                'Rôles du compte mis à jour.'
            );
            $this->database->commit();
        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    private function countActiveAdministrators(): int
    {
        return (int) $this->database->query(
            "SELECT COUNT(DISTINCT u.id_utilisateur)
             FROM utilisateurs_systeme u
             INNER JOIN iam_user_roles ur
               ON ur.id_utilisateur = u.id_utilisateur
             WHERE ur.role_code = 'ADMINISTRATEUR'
               AND u.statut_compte = 'ACTIF'"
        )->fetchColumn();
    }

    private function rollback(): void
    {
        if ($this->database->inTransaction()) {
            $this->database->rollBack();
        }
    }
}
