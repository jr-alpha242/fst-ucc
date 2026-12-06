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

    public function submit(int $actorId, int $candidatureId, string $ipAddress): void
    {
        $this->requireTransaction();
        $oldState = $this->repository->findStateForUpdate($candidatureId);
        if ($oldState === null) {
            throw new DomainException('Candidature introuvable.');
        }
        if ($oldState !== 'BROUILLON') {
            throw new DomainException('Seule une candidature en brouillon peut être soumise.');
        }
        $this->repository->updateState($candidatureId, 'SOUMIS');
        $this->emitTransition($candidatureId, $actorId, $oldState, 'SOUMIS');
        $this->auditService->record(
            $actorId,
            'CANDIDATURE',
            'SOUMISSION',
            ['id_candidature' => $candidatureId, 'etat_workflow' => $oldState],
            ['id_candidature' => $candidatureId, 'etat_workflow' => 'SOUMIS'],
            'Candidature soumise avec succès.',
            $ipAddress
        );
    }

    public function regularize(int $actorId, int $candidatureId, string $ipAddress): void
    {
        $this->requireTransaction();
        $oldState = $this->repository->findStateForUpdate($candidatureId);
        if ($oldState === null) {
            throw new DomainException('Candidature introuvable.');
        }
        if ($oldState !== 'A_CORRIGER') {
            throw new DomainException('Seule une candidature à corriger peut être régularisée.');
        }
        $this->repository->updateState($candidatureId, 'EN_VERIFICATION');
        $this->emitTransition($candidatureId, $actorId, $oldState, 'EN_VERIFICATION');
        $this->auditService->record(
            $actorId,
            'CANDIDATURE',
            'REGULARISATION',
            ['id_candidature' => $candidatureId, 'etat_workflow' => $oldState],
            ['id_candidature' => $candidatureId, 'etat_workflow' => 'EN_VERIFICATION'],
            'Dossier régularisé et transmis en vérification.',
            $ipAddress
        );
    }

    public function startInstruction(int $actorId, int $candidatureId, string $ipAddress): void
    {
        $this->requireTransaction();
        $oldState = $this->repository->findStateForUpdate($candidatureId);
        if ($oldState === null) {
            throw new DomainException('Candidature introuvable.');
        }
        if (!in_array($oldState, ['SOUMIS', 'A_CORRIGER'], true)) {
            throw new DomainException('Cette candidature ne peut pas être placée en instruction.');
        }
        if ($oldState === 'SOUMIS') {
            $this->repository->updateState($candidatureId, 'EN_VERIFICATION');
            $this->emitTransition($candidatureId, $actorId, $oldState, 'EN_VERIFICATION');
            $this->auditService->record(
                $actorId,
                'VERIFICATION',
                'DEBUT_INSTRUCTION',
                ['id_candidature' => $candidatureId, 'etat_workflow' => $oldState],
                ['id_candidature' => $candidatureId, 'etat_workflow' => 'EN_VERIFICATION'],
                'Instruction du dossier commencée.',
                $ipAddress
            );
        }
    }

    public function requestCorrection(
        int $actorId,
        int $candidatureId,
        string $ipAddress,
        string $reason
    ): void
    {
        $this->requireTransaction();
        $reason = trim($reason);
        if ($reason === '') {
            throw new DomainException('Le motif de régularisation est obligatoire.');
        }
        $oldState = $this->repository->findStateForUpdate($candidatureId);
        if (!in_array($oldState, ['SOUMIS', 'EN_VERIFICATION'], true)) {
            throw new DomainException('Une demande de correction n’est pas autorisée dans cet état.');
        }
        $this->repository->updateState($candidatureId, 'A_CORRIGER');
        $this->emitTransition(
            $candidatureId,
            $actorId,
            $oldState,
            'A_CORRIGER',
            $reason
        );
        $this->auditService->record(
            $actorId,
            'VERIFICATION',
            'DEMANDE_CORRECTION',
            ['id_candidature' => $candidatureId, 'etat_workflow' => $oldState],
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => 'A_CORRIGER',
                'motif' => $reason
            ],
            'Demande de régularisation ouverte.',
            $ipAddress
        );
    }

    public function reject(
        int $actorId,
        int $candidatureId,
        string $ipAddress,
        string $reason
    ): void
    {
        $this->requireTransaction();
        $reason = trim($reason);
        if ($reason === '') {
            throw new DomainException('Le motif du rejet est obligatoire.');
        }
        $oldState = $this->repository->findStateForUpdate($candidatureId);
        if (!in_array($oldState, ['SOUMIS', 'EN_VERIFICATION', 'ELIGIBLE'], true)) {
            throw new DomainException('Cette candidature ne peut pas être rejetée dans son état actuel.');
        }
        $this->repository->updateState($candidatureId, 'REJETE');
        $this->emitTransition(
            $candidatureId,
            $actorId,
            $oldState,
            'REJETE',
            $reason
        );
        $this->auditService->record(
            $actorId,
            'VERIFICATION',
            'REJET_MOTIVE',
            ['id_candidature' => $candidatureId, 'etat_workflow' => $oldState],
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => 'REJETE',
                'motif' => $reason
            ],
            'Candidature rejetée avec motif.',
            $ipAddress
        );
    }

    public function declareEligible(
        int $actorId,
        int $candidatureId,
        string $ipAddress,
        ?string $reason = null
    ): void
    {
        $this->requireTransaction();
        $oldState = $this->repository->findStateForUpdate($candidatureId);
        if ($oldState !== 'EN_VERIFICATION') {
            throw new DomainException('Seul un dossier en vérification peut être déclaré éligible.');
        }
        $this->repository->updateState($candidatureId, 'ELIGIBLE');
        $this->emitTransition(
            $candidatureId,
            $actorId,
            $oldState,
            'ELIGIBLE',
            $reason !== null && trim($reason) !== '' ? trim($reason) : null
        );
        $this->auditService->record(
            $actorId,
            'VERIFICATION',
            'DOSSIER_ELIGIBLE',
            ['id_candidature' => $candidatureId, 'etat_workflow' => $oldState],
            [
                'id_candidature' => $candidatureId,
                'etat_workflow' => 'ELIGIBLE',
                'motif' => $reason
            ],
            'Dossier déclaré éligible après instruction.',
            $ipAddress
        );
    }

    public function expireRegularizations(string $ipAddress): int
    {
        $this->requireTransaction();
        $statement = $this->database->prepare(
            "SELECT c.id_candidature
             FROM candidatures c
             INNER JOIN dossiers_candidature d
               ON d.id_candidature=c.id_candidature
             WHERE c.etat_workflow='A_CORRIGER'
               AND d.delai_regularisation IS NOT NULL
               AND d.delai_regularisation < CURRENT_TIMESTAMP
             FOR UPDATE"
        );
        $statement->execute();
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $count = 0;
        foreach ($rows as $row) {
            $candidateId = (int) $row['id_candidature'];
            $this->repository->updateState($candidateId, 'REJETE');
            $this->emitTransition($candidateId, null, 'A_CORRIGER', 'REJETE');
            $this->auditService->record(
                null,
                'WORKFLOW',
                'EXPIRATION_REGULARISATION',
                ['etat_workflow' => 'A_CORRIGER'],
                ['etat_workflow' => 'REJETE'],
                'Expiration automatique du délai de régularisation.',
                $ipAddress,
                null,
                'WORKFLOW',
                'Tâche automatique'
            );
            $count++;
        }
        return $count;
    }

    private function emitTransition(
        int $candidatureId,
        ?int $actorId,
        string $oldState,
        string $newState,
        ?string $reason = null
    ): void {
        $transitionReason = $reason
            ?? ($actorId === null
                ? 'Expiration du délai de régularisation.'
                : null);
        $this->repository->recordStateHistory(
            $candidatureId,
            $actorId,
            $oldState,
            $newState,
            $transitionReason
        );
        $payload = [
            'ancien_etat' => $oldState,
            'nouvel_etat' => $newState
        ];
        if ($transitionReason !== null) {
            $payload['motif'] = $transitionReason;
        }
        $this->repository->emitBusinessEvent(
            $candidatureId,
            $actorId,
            'CANDIDATURE_ETAT_CHANGE',
            $payload
        );
    }

    private function requireTransaction(): void
    {
        if (!$this->database->inTransaction()) {
            throw new RuntimeException(
                'Cette transition doit être exécutée dans une transaction.'
            );
        }
    }
}
