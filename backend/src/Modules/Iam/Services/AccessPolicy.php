<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Iam\Models\Role;

final class AccessPolicy
{
    public static function isRoleAllowed(?string $role, array $allowedRoles): bool
    {
        if ($role === null || $allowedRoles === []) {
            return false;
        }

        return in_array($role, $allowedRoles, true);
    }

    public static function administrator(): array
    {
        return [Role::ADMINISTRATEUR];
    }

    public static function sensitiveAuditReaders(): array
    {
        return [
            Role::ADMINISTRATEUR,
            Role::DSI,
            Role::RESPONSABLE_FACULTE
        ];
    }
}
