<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Publication\Services;

use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Publication\Repositories\PublicationRepository;
use DomainException;
use InvalidArgumentException;

final class PublicationService
{
    public function __construct(
        private readonly PublicationRepository $repository,
        private readonly AuditService $auditService
    ) {}

    public function produce(int $sessionId, int $actorId, string $ip): array
    {
        if (!$this->repository->isClosed($sessionId)) {
            throw new DomainException(
                'La délibération doit être clôturée avant la production des résultats.'
            );
        }
        $produced = $this->repository->produceIndividualResults($sessionId);
        $this->auditService->record(
            $actorId,
            'PUBLICATION',
            'PRODUCTION_RESULTATS',
            null,
            ['id_session' => $sessionId, 'nombre' => $produced],
            'Résultats individuels produits.',
            $ip
        );
        return ['nombre' => $produced];
    }

    public function schedule(int $sessionId, int $actorId, string $date, string $ip): array
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
        if ($parsed === false) {
            throw new InvalidArgumentException(
                'Date de publication invalide.'
            );
        }
        if (!$this->repository->isClosed($sessionId)) {
            throw new DomainException(
                'La délibération doit être clôturée avant programmation.'
            );
        }
        $this->repository->schedule($sessionId, $parsed->format('Y-m-d H:i:s'), $actorId);
        $this->auditService->record(
            $actorId,
            'PUBLICATION',
            'PROGRAMMATION',
            null,
            ['id_session' => $sessionId, 'date' => $parsed->format('Y-m-d H:i:s')],
            'Publication programmée.',
            $ip
        );
        return ['date_publication' => $parsed->format('Y-m-d H:i:s')];
    }

    public function publish(int $sessionId, int $actorId, string $ip): array
    {
        if (!$this->repository->isClosed($sessionId)) {
            throw new DomainException(
                'La délibération doit être clôturée avant publication.'
            );
        }
        $produced = $this->repository->produceIndividualResults($sessionId);
        $this->repository->publish($sessionId, $actorId, null);
        $this->auditService->record(
            $actorId,
            'PUBLICATION',
            'PUBLICATION_SESSION',
            null,
            ['id_session' => $sessionId, 'nombre_produits' => $produced],
            'Résultats publiés.',
            $ip
        );
        return ['nombre_resultats' => $produced];
    }

    public function mine(int $userId): ?array
    {
        return $this->repository->mine($userId);
    }
}
