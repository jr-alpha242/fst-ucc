<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Controllers;

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\RolePermissionService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class RolePermissionController extends Controller
{
    public function __construct(
        private readonly RolePermissionService $service,
        private readonly SessionManager $sessionManager
    ) {
        parent::__construct();
    }

    public function index(): void
    {
        try {
            Response::success(
                'Rôles et permissions récupérés.',
                $this->service->matrix()
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de récupérer les habilitations.', 500);
        }
    }

    public function userRoles(): void
    {
        $userId = filter_var(
            $this->request->getQueryParams()['id_utilisateur'] ?? null,
            FILTER_VALIDATE_INT
        );
        if ($userId === false || $userId === null || $userId <= 0) {
            Response::error('Identifiant de compte invalide.', 422);
        }

        try {
            Response::success('Rôles du compte récupérés.', [
                'roles' => $this->service->userRoles((int) $userId)
            ]);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de récupérer les rôles du compte.', 500);
        }
    }

    public function assignUserRoles(): void
    {
        $body = $this->request->getBody();
        $userId = filter_var($body['id_utilisateur'] ?? null, FILTER_VALIDATE_INT);
        $roles = $body['roles'] ?? null;
        $primaryRole = $body['role_principal'] ?? null;

        if (
            $userId === false
            || $userId === null
            || $userId <= 0
            || !is_array($roles)
            || !is_string($primaryRole)
        ) {
            Response::error('Les rôles à attribuer sont invalides.', 422);
        }

        try {
            $this->service->setUserRoles(
                $this->actorId(),
                (int) $userId,
                $roles,
                $primaryRole
            );
            Response::success('Les rôles du compte ont été mis à jour.');
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            Response::error(
                $exception->getMessage(),
                (int) $exception->getCode() ?: 403
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de mettre à jour les rôles du compte.', 500);
        }
    }

    public function updateRolePermissions(): void
    {
        $body = $this->request->getBody();
        $roleCode = $body['role_code'] ?? null;
        $permissions = $body['permissions'] ?? null;

        if (!is_string($roleCode) || !is_array($permissions)) {
            Response::error('Les permissions du rôle sont invalides.', 422);
        }

        try {
            $this->service->setRolePermissions(
                $this->actorId(),
                $roleCode,
                $permissions
            );
            Response::success('Les permissions du rôle ont été mises à jour.');
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de mettre à jour les permissions.', 500);
        }
    }

    private function actorId(): int
    {
        $user = $this->sessionManager->getUser();
        if (!is_array($user) || (int) ($user['id'] ?? 0) < 1) {
            Response::error('Authentification requise.', 401);
        }

        return (int) $user['id'];
    }
}
