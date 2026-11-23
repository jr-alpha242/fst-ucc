<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Workflow\Services;

use FstUcc\Backend\Modules\Workflow\Repositories\WorkflowRepository;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use DomainException;
use RuntimeException;
use PDO;

final class WorkflowService
{
    public function __construct(
        private readonly PDO $database,
        private readonly WorkflowRepository $repository,
        private readonly AuditService $auditService
    ) {
    }

    /**
     * Soumet une candidature en brouillon.
     * Transition : BROUILLON -> SOUMIS
     */
    public function submit(
        int $actorId,
        int $candidatureId,
        string $ipAddress
    ): void {
        if (!$this->database->inTransaction()) {
            throw new RuntimeException(
                'La soumission doit être exécutée dans une transaction.'
            );
        }

        $oldState = $this->repository->findStateForUpdate($candidatureId);

        if ($oldState === null) {
            throw new DomainException('Candidature introuvable.');
        }

        if ($oldState !== 'BROUILLON') {
            throw new DomainException(
                'Seule une candidature en brouillon peut être soumise.'
            );
        }

        $this->repository->updateState($candidatureId, 'SOUMIS');

        $this->auditService->record(
            $actorId,
            'CANDIDATURE',
            'SOUMISSION',
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => $oldState
            ],
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => 'SOUMIS'
            ],
            'Candidature soumise avec succès.',
            $ipAddress
        );
    }

    /**
     * Valide la régularisation d'un dossier.
     * Transition : A_CORRIGER -> EN_VERIFICATION
     */
    public function regularize(
        int $actorId,
        int $candidatureId,
        string $ipAddress
    ): void {
        if (!$this->database->inTransaction()) {
            throw new RuntimeException(
                'La régularisation doit être exécutée dans une transaction.'
            );
        }

        $oldState = $this->repository->findStateForUpdate($candidatureId);

        if ($oldState === null) {
            throw new DomainException('Candidature introuvable.');
        }

        if ($oldState !== 'A_CORRIGER') {
            throw new DomainException(
                'Seule une candidature à corriger peut être régularisée.'
            );
        }

        $this->repository->updateState(
            $candidatureId,
            'EN_VERIFICATION'
        );

        $this->auditService->record(
            $actorId,
            'CANDIDATURE',
            'REGULARISATION',
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => $oldState
            ],
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => 'EN_VERIFICATION'
            ],
            'Dossier régularisé et transmis en vérification.',
            $ipAddress
        );
    }
}
