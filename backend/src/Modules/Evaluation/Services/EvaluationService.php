<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Evaluation\Services;

use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Evaluation\Repositories\EvaluationRepository;
use DomainException;
use InvalidArgumentException;

final class EvaluationService
{
    public function __construct(
        private readonly EvaluationRepository $repository,
        private readonly AuditService $auditService,
        private readonly AnonymatEncryptionService $anonymatEncryption
    ) {
    }

    public function generateAnonymats(
        int $sessionId,
        int $actorId,
        string $ipAddress
    ): array {
        $dossiers = $this->repository->eligibleDossiers($sessionId);
        if ($dossiers === []) {
            throw new DomainException('Aucun dossier éligible pour cette session.');
        }
        $generated = 0;
        foreach ($dossiers as $index => $dossier) {
            $anonymat = 'ANO-' . str_pad((string) $sessionId, 3, '0', STR_PAD_LEFT)
                . '-' . str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT);
            $anonymatCipher = $this->anonymatEncryption->encrypt($anonymat);
            $convocationCipher = $this->anonymatEncryption->encrypt(
                (string) $dossier['id_dossier']
            );
            $copyId = $this->repository->createAnonymat(
                $sessionId,
                (int) $dossier['id_dossier'],
                null,
                (int) $dossier['id_filiere'],
                $anonymat,
                $convocationCipher,
                $anonymatCipher
            );
            if ($copyId > 0) {
                $generated++;
            }
        }
        $this->auditService->record(
            $actorId,
            'EVALUATION',
            'GENERATION_ANONYMAT',
            null,
            ['id_session' => $sessionId, 'nombre_anonymats' => $generated],
            'Numéros d’anonymat générés.',
            $ipAddress
        );
        return [
            'nombre' => $generated,
            'session_id' => $sessionId
        ];
    }

    public function copies(int $correctorId, ?string $search = null): array
    {
        return $this->repository->copiesForCorrector($correctorId, $search);
    }

    public function copy(int $correctorId, string $anonymat): ?array
    {
        $anonymat = trim($anonymat);
        if (!preg_match('/^ANO-[A-Z0-9-]+$/', strtoupper($anonymat))) {
            throw new InvalidArgumentException('Numéro d’anonymat invalide.');
        }
        return $this->repository->findCopyForCorrector(
            $correctorId,
            strtoupper($anonymat)
        );
    }

    public function saveNote(
        int $correctorId,
        string $anonymat,
        float $value,
        float $scale,
        int $actorId,
        string $ipAddress
    ): array {
        $copy = $this->copy($correctorId, $anonymat);
        if ($copy === null) {
            throw new DomainException('Copie introuvable ou non attribuée.');
        }
        if ($scale <= 0 || $value < 0 || $value > $scale) {
            throw new InvalidArgumentException(
                'La note doit être comprise entre 0 et le barème.'
            );
        }
        $this->repository->saveNote(
            (int) $copy['id_copie'],
            $correctorId,
            $value,
            $scale
        );
        $this->auditService->record(
            $actorId,
            'EVALUATION',
            'SAISIE_NOTE_ANONYME',
            null,
            ['numero_anonymat' => strtoupper(trim($anonymat)), 'bareme' => $scale],
            'Note enregistrée par numéro d’anonymat.',
            $ipAddress
        );
        return [
            'numero_anonymat' => strtoupper(trim($anonymat)),
            'valeur' => $value,
            'bareme' => $scale
        ];
    }

    public function coherence(int $sessionId): array
    {
        return $this->repository->coherence($sessionId);
    }

    public function consolidate(
        int $sessionId,
        int $actorId,
        string $ipAddress
    ): array {
        $result = $this->repository->consolidate($sessionId, $actorId);
        $this->auditService->record(
            $actorId,
            'EVALUATION',
            'CONSOLIDATION_RESULTATS',
            null,
            ['id_session' => $sessionId],
            'Résultats d’évaluation consolidés.',
            $ipAddress
        );
        return $result;
    }

    public function assignCopies(
        int $correctorId,
        int $matterId,
        int $limit,
        int $actorId,
        string $ipAddress
    ): array {
        $count = $this->repository->assignCopies(
            $correctorId,
            $matterId,
            $limit
        );
        $this->auditService->record(
            $actorId,
            'EVALUATION',
            'ASSIGNATION_COPIES',
            null,
            ['id_correcteur' => $correctorId, 'nombre' => $count],
            'Copies attribuées au correcteur.',
            $ipAddress
        );
        return ['nombre' => $count];
    }
}
