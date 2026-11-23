<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Audit\Services;

use FstUcc\Backend\Modules\Audit\Repositories\AuditRepository;
use InvalidArgumentException;

final class AuditService
{
    public function __construct(
        private readonly AuditRepository $repository
    ) {
    }

    public function record(
        ?int $actorId,
        string $object,
        string $action,
        ?array $oldValue,
        ?array $newValue,
        string $result,
        ?string $ipAddress = null,
        ?string $roleCode = null,
        ?string $module = null,
        ?string $actorLabel = null
    ): void {
        if (($actorId === null || $actorId <= 0) && trim((string) $actorLabel) === '') {
            throw new InvalidArgumentException('Identifiant de l’acteur invalide.');
        }

        if (trim($object) === '' || trim($action) === '') {
            throw new InvalidArgumentException('Objet ou action d’audit invalide.');
        }

        $module ??= $this->moduleForObject($object);
        $this->repository->record(
            $actorId,
            $object,
            $action,
            $oldValue,
            $newValue,
            $result,
            $ipAddress,
            $roleCode,
            $module,
            $actorLabel
        );
    }

    public function search(
        ?string $search,
        ?string $action,
        ?string $object,
        ?string $from,
        ?string $to,
        int $limit,
        int $offset,
        ?string $user = null,
        bool $includeDetails = false,
        ?string $role = null,
        ?string $module = null,
        ?int $snapshot = null
    ): array {
        return $this->repository->search(
            $search,
            $action,
            $object,
            $from,
            $to,
            $limit,
            $offset,
            $user,
            $includeDetails,
            $role,
            $module,
            $snapshot
        );
    }

    public function count(
        ?string $search,
        ?string $action,
        ?string $object,
        ?string $from,
        ?string $to,
        ?string $user = null,
        ?string $role = null,
        ?string $module = null,
        ?int $snapshot = null
    ): int {
        return $this->repository->count(
            $search,
            $action,
            $object,
            $from,
            $to,
            $user,
            $role,
            $module,
            $snapshot
        );
    }

    public function latestId(): int
    {
        return $this->repository->latestId();
    }

    private function moduleForObject(string $object): string
    {
        $normalized = strtoupper($object);

        foreach ([
            'IAM' => ['COMPTE', 'ROLE', 'HABILITATION', 'ACCES', 'UTILISATEUR'],
            'AUTH' => ['AUTH', 'CONNEXION', 'DECONNEXION', '2FA', 'RECUPERATION'],
            'CANDIDATURE' => ['CANDIDATURE', 'DOSSIER', 'PIECE'],
            'WORKFLOW' => ['WORKFLOW', 'TRANSITION'],
            'AUDIT' => ['AUDIT', 'JOURNAL'],
        ] as $module => $markers) {
            foreach ($markers as $marker) {
                if (str_contains($normalized, $marker)) {
                    return $module;
                }
            }
        }

        return 'AUTRE';
    }
}
