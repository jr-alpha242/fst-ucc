<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Models;

class Role
{
    public const CANDIDAT = 'CANDIDAT';
    public const AGENT_CENTRE = 'AGENT_CENTRE';
    public const AGENT_ADMINISTRATIF = 'AGENT_ADMINISTRATIF';
    public const SECRETAIRE_ACADEMIQUE = 'SECRETAIRE_ACADEMIQUE';
    public const CORRECTEUR = 'CORRECTEUR';
    public const MEMBRE_COMMISSION = 'MEMBRE_COMMISSION';
    public const RESPONSABLE_FACULTE = 'RESPONSABLE_FACULTE';
    public const ADMINISTRATEUR = 'ADMINISTRATEUR';
    public const DSI = 'DSI';

    public static function all(): array
    {
        return [
            self::CANDIDAT,
            self::AGENT_CENTRE,
            self::AGENT_ADMINISTRATIF,
            self::SECRETAIRE_ACADEMIQUE,
            self::CORRECTEUR,
            self::MEMBRE_COMMISSION,
            self::RESPONSABLE_FACULTE,
            self::ADMINISTRATEUR,
            self::DSI
        ];
    }

    public static function isValid(string $role): bool
    {
        return in_array($role, self::all(), true);
    }

    public static function requiresTwoFactor(string $role): bool
    {
        return in_array($role, [
            self::AGENT_CENTRE,
            self::AGENT_ADMINISTRATIF,
            self::SECRETAIRE_ACADEMIQUE,
            self::CORRECTEUR,
            self::MEMBRE_COMMISSION,
            self::RESPONSABLE_FACULTE,
            self::ADMINISTRATEUR,
            self::DSI
        ], true);
    }

    public static function getLabel(string $role): string
    {
        $labels = [
            self::CANDIDAT => 'Candidat',
            self::AGENT_CENTRE => 'Agent de centre',
            self::AGENT_ADMINISTRATIF => 'Agent administratif',
            self::SECRETAIRE_ACADEMIQUE => 'Secrétaire académique',
            self::CORRECTEUR => 'Correcteur',
            self::MEMBRE_COMMISSION => 'Membre de commission',
            self::RESPONSABLE_FACULTE => 'Responsable de faculté',
            self::ADMINISTRATEUR => 'Administrateur',
            self::DSI => 'Directeur des systèmes d’information'
        ];

        return $labels[$role] ?? 'Rôle inconnu';
    }
}