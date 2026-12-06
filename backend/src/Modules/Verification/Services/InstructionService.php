<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Verification\Services;

use DomainException;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Verification\Repositories\InstructionRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class InstructionService
{
    public function __construct(
        private readonly PDO $database,
        private readonly InstructionRepository $repository,
        private readonly WorkflowService $workflowService,
        private readonly AuditService $auditService
    ) {
    }

    public function listForCenter(?int $centerId, string $search = '', string $status = ''): array
    {
        return $this->repository->listForCenter($centerId, $search, $status);
    }

    public function listCenters(): array
    {
        return $this->repository->listCenters();
    }

    public function getDetail(?int $centerId, int $candidatureId): ?array
    {
        return $this->repository->findForCenter($centerId, $candidatureId);
    }

    public function checkCompleteness(?int $centerId, int $candidatureId): array
    {
        $detail = $this->repository->findForCenter($centerId, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre périmètre.');
        }

        $missing = $this->repository->missingRequiredPieces($candidatureId);
        return [
            'id_candidature' => $candidatureId,
            'complet' => $missing === [],
            'pieces_manquantes' => $missing
        ];
    }

    public function getPiece(?int $centerId, int $pieceId): ?array
    {
        return $this->repository->findPieceForCenter($centerId, $pieceId);
    }

    public function startInstruction(
        ?int $centerId,
        int $actorId,
        int $candidatureId,
        string $ipAddress
    ): array {
        $detail = $this->repository->findForCenter($centerId, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre périmètre.');
        }
        $this->database->beginTransaction();
        try {
            $this->workflowService->startInstruction(
                $actorId,
                $candidatureId,
                $ipAddress
            );
            $this->repository->recordInstruction([
                'id_candidature' => $candidatureId,
                'id_utilisateur' => $actorId,
                'role_utilisateur' => 'SECRETAIRE_ACADEMIQUE',
                'type_decision' => 'COMPLETUDE',
                'resultat' => 'INSTRUCTION_OUVERT'
            ]);
            $this->database->commit();
            return ['etat_workflow' => 'EN_VERIFICATION'];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function controlProfile(
        ?int $centerId,
        int $actorId,
        string $actorRole,
        int $candidatureId,
        bool $eligible,
        string $motif,
        string $ipAddress
    ): array {
        $detail = $this->repository->findForCenter($centerId, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre périmètre.');
        }
        if (!$eligible && trim($motif) === '') {
            throw new InvalidArgumentException(
                'Une justification est obligatoire lorsqu’un profil n’est pas éligible.'
            );
        }

        $this->database->beginTransaction();
        try {
            $this->repository->recordInstruction([
                'id_candidature' => $candidatureId,
                'id_utilisateur' => $actorId,
                'role_utilisateur' => $actorRole,
                'type_decision' => 'ELIGIBILITE_PROFIL',
                'resultat' => $eligible ? 'ELIGIBLE' : 'NON_ELIGIBLE',
                'motif' => trim($motif) !== '' ? trim($motif) : null
            ]);
            $this->auditService->record(
                $actorId,
                'VERIFICATION',
                'CONTROLE_ELIGIBILITE_PROFIL',
                ['id_candidature' => $candidatureId],
                ['eligibilite' => $eligible ? 'ELIGIBLE' : 'NON_ELIGIBLE'],
                'Contrôle d’éligibilité du profil enregistré.',
                $ipAddress
            );
            $this->database->commit();
            return [
                'eligibilite' => $eligible ? 'ELIGIBLE' : 'NON_ELIGIBLE'
            ];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function controlPiece(
        ?int $centerId,
        int $actorId,
        string $actorRole,
        int $pieceId,
        string $status,
        ?string $motif,
        string $ipAddress
    ): array {
        $piece = $this->repository->findPieceForCenter($centerId, $pieceId);
        if ($piece === null) {
            throw new DomainException('Pièce introuvable dans votre périmètre.');
        }

        $status = strtoupper(trim($status));
        if (!in_array($status, ['CONFORME', 'NON_CONFORME'], true)) {
            throw new InvalidArgumentException('Résultat du contrôle invalide.');
        }
        $motif = $motif !== null ? trim($motif) : null;
        if ($status === 'NON_CONFORME' && ($motif === null || $motif === '')) {
            throw new InvalidArgumentException('Un motif est obligatoire pour une pièce non conforme.');
        }

        $this->database->beginTransaction();
        try {
            $this->repository->controlPiece(
                $pieceId,
                $actorId,
                $actorRole,
                $status,
                $motif
            );
            $this->repository->recordInstruction([
                'id_candidature' => (int) $piece['id_candidature'],
                'id_utilisateur' => $actorId,
                'role_utilisateur' => $actorRole,
                'type_decision' => 'CONFORMITE_PIECE',
                'resultat' => $status,
                'motif' => $motif,
                'id_piece' => $pieceId
            ]);
            $this->auditService->record(
                $actorId,
                'VERIFICATION',
                'CONTROLE_PIECE',
                ['id_piece' => $pieceId],
                ['statut_validite' => $status],
                'Contrôle de conformité de pièce enregistré.',
                $ipAddress
            );
            $this->database->commit();
            return ['id_piece' => $pieceId, 'statut_validite' => $status];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function requestCorrection(
        ?int $centerId,
        int $actorId,
        string $actorRole,
        int $candidatureId,
        string $motif,
        int $days,
        string $ipAddress
    ): array {
        $detail = $this->repository->findForCenter($centerId, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre périmètre.');
        }
        $motif = trim($motif);
        if ($motif === '') {
            throw new InvalidArgumentException('Le motif de régularisation est obligatoire.');
        }
        if ($days < 1 || $days > 90) {
            throw new InvalidArgumentException('Le délai doit être compris entre 1 et 90 jours.');
        }

        $deadline = (new \DateTimeImmutable('today'))->modify("+{$days} days")->format('Y-m-d 23:59:59');
        $this->database->beginTransaction();
        try {
            $this->workflowService->requestCorrection(
                $actorId,
                $candidatureId,
                $ipAddress,
                $motif
            );
            $this->repository->updateDeadline($candidatureId, $deadline);
            $this->repository->recordInstruction([
                'id_candidature' => $candidatureId,
                'id_utilisateur' => $actorId,
                'role_utilisateur' => $actorRole,
                'type_decision' => 'DEMANDE_CORRECTION',
                'resultat' => 'A_CORRIGER',
                'motif' => $motif
            ]);
            $this->database->commit();
            return [
                'etat_workflow' => 'A_CORRIGER',
                'delai_regularisation' => $deadline
            ];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function reject(
        ?int $centerId,
        int $actorId,
        string $actorRole,
        int $candidatureId,
        string $motif,
        string $ipAddress
    ): array {
        $detail = $this->repository->findForCenter($centerId, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre périmètre.');
        }
        $motif = trim($motif);
        if ($motif === '') {
            throw new InvalidArgumentException('Le motif du rejet est obligatoire.');
        }
        $this->database->beginTransaction();
        try {
            $this->workflowService->reject(
                $actorId,
                $candidatureId,
                $ipAddress,
                $motif
            );
            $this->repository->recordInstruction([
                'id_candidature' => $candidatureId,
                'id_utilisateur' => $actorId,
                'role_utilisateur' => $actorRole,
                'type_decision' => 'REJET',
                'resultat' => 'REJETE',
                'motif' => $motif
            ]);
            $this->database->commit();
            return ['etat_workflow' => 'REJETE'];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function declareEligible(
        ?int $centerId,
        int $actorId,
        string $actorRole,
        int $candidatureId,
        string $motif,
        string $ipAddress
    ): array {
        $detail = $this->repository->findForCenter($centerId, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre périmètre.');
        }
        if (!$this->repository->hasAllRequiredPieces($candidatureId)) {
            throw new DomainException('Le dossier n’a pas toutes les pièces obligatoires.');
        }
        if (!$this->repository->allPiecesConforme($candidatureId)) {
            throw new DomainException('Toutes les pièces doivent être déclarées conformes.');
        }
        if (!$this->repository->hasProfileEligibilityDecision($candidatureId, true)) {
            throw new DomainException('Le profil doit avoir été déclaré éligible.');
        }
        foreach ($detail['pieces'] as $piece) {
            if (($piece['statut_validite'] ?? '') !== 'CONFORME') {
                throw new DomainException('Toutes les pièces doivent être conformes avant l’éligibilité.');
            }
        }
        if ($detail['statut_conformite'] === 'A_CORRIGER') {
            throw new DomainException('Une régularisation est encore en cours.');
        }

        $this->database->beginTransaction();
        try {
            $eligibilityReason = trim($motif) !== ''
                ? trim($motif)
                : 'Contrôles requis satisfaits.';
            $this->workflowService->declareEligible(
                $actorId,
                $candidatureId,
                $ipAddress,
                $eligibilityReason
            );
            $this->repository->recordInstruction([
                'id_candidature' => $candidatureId,
                'id_utilisateur' => $actorId,
                'role_utilisateur' => $actorRole,
                'type_decision' => 'ELIGIBILITE_DOSSIER',
                'resultat' => 'ELIGIBLE',
                'motif' => $eligibilityReason
            ]);
            $this->database->commit();
            return ['etat_workflow' => 'ELIGIBLE'];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function transfer(
        int $actorId,
        string $actorRole,
        int $candidatureId,
        int $destination,
        ?string $motif,
        int $originCenter,
        string $ipAddress
    ): array {
        $detail = $this->repository->findForCenter($originCenter, $candidatureId);
        if ($detail === null) {
            throw new DomainException('Candidature introuvable dans votre centre d’origine.');
        }
        if ($destination <= 0 || $destination === $originCenter) {
            throw new InvalidArgumentException('Le centre de destination est invalide.');
        }
        if ($this->repository->findCenter($destination) === null) {
            throw new InvalidArgumentException('Centre de destination introuvable.');
        }

        $this->repository->transfer(
            $candidatureId,
            $originCenter,
            $destination,
            $actorId,
            $motif
        );
        $this->repository->recordInstruction([
            'id_candidature' => $candidatureId,
            'id_utilisateur' => $actorId,
            'role_utilisateur' => $actorRole,
            'type_decision' => 'TRANSFERT',
            'resultat' => 'TRANSFERE',
            'motif' => $motif,
            'id_centre_origine' => $originCenter,
            'id_centre_destination' => $destination
        ]);
        $this->auditService->record(
            $actorId,
            'CANDIDATURE',
            'TRANSFERT_CENTRE',
            ['id_candidature' => $candidatureId, 'id_centre' => $originCenter],
            ['id_candidature' => $candidatureId, 'id_centre' => $destination],
            'Candidature transférée vers un autre centre.',
            $ipAddress
        );
        return [
            'id_centre_origine' => $originCenter,
            'id_centre_destination' => $destination
        ];
    }
}
