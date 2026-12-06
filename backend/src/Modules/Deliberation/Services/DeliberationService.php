<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Deliberation\Services;

use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Deliberation\Repositories\DeliberationRepository;
use FstUcc\Backend\Modules\Evaluation\Services\AnonymatEncryptionService;
use DomainException;
use InvalidArgumentException;
use PDO;

final class DeliberationService
{
    public function __construct(
        private readonly DeliberationRepository $repository,
        private readonly AuditService $auditService,
        private readonly ?PDO $evaluationDatabase = null,
        private readonly ?AnonymatEncryptionService $anonymatEncryption = null
    ) {}

    public function setThreshold(int $sessionId, float $threshold, int $actorId, string $ip): array
    {
        if ($threshold < 0 || $threshold > 20) {
            throw new InvalidArgumentException('Le seuil doit être compris entre 0 et 20.');
        }
        $this->repository->setThreshold($sessionId, $threshold);
        $this->auditService->record($actorId,'DELIBERATION','FIXATION_SEUIL',null,['seuil'=>$threshold],'Seuil fixé.', $ip);
        return ['seuil_reussite'=>$threshold];
    }

    public function provisional(int $sessionId): array
    {
        $threshold = $this->repository->threshold($sessionId);
        return [
            'seuil_reussite'=>$threshold,
            'candidats'=>$this->repository->provisionalCandidates($sessionId)
        ];
    }

    public function close(int $sessionId, int $actorId, string $ip): array
    {
        $threshold = $this->repository->threshold($sessionId);
        if ($threshold === null) {
            throw new DomainException('Le seuil de réussite doit être fixé avant la clôture.');
        }
        if (!$this->repository->isConsolidated($sessionId)) {
            throw new DomainException(
                'La consolidation P5 doit être validée avant la clôture.'
            );
        }
        $deliberationId = $this->repository->findOrCreateDeliberation($sessionId, 1, $threshold);
        $this->repository->close($sessionId, $deliberationId, $actorId);
        $levee = 0;
        if ($this->evaluationDatabase !== null && $this->anonymatEncryption !== null) {
            $statement = $this->evaluationDatabase->prepare(
                'SELECT id_dossier, numero_anonymat_chiffre
                 FROM correspondance_anonymat
                 WHERE id_dossier IS NOT NULL'
            );
            $statement->execute();
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                try {
                    $anonymat = $this->anonymatEncryption->decrypt(
                        (string) $row['numero_anonymat_chiffre']
                    );
                } catch (\Throwable) {
                    continue;
                }
                $mapping = $this->repository->findCandidateMapping(
                    (int) $row['id_dossier'],
                    $sessionId
                );
                if ($mapping === null) {
                    continue;
                }
                $this->repository->recordLevee(
                    $sessionId,
                    (int) $mapping['id_candidature'],
                    (int) $row['id_dossier'],
                    $anonymat,
                    $actorId
                );
                $levee++;
            }
            $this->repository->markAnonymatLevee(
                $sessionId,
                $levee
            );
        }
        $this->auditService->record($actorId,'DELIBERATION','CLOTURE',null,['id_session'=>$sessionId],'Délibération clôturée.', $ip);
        return ['id_session'=>$sessionId,'id_deliberation'=>$deliberationId,'statut'=>'CLOTUREE','anonymat_leve'=>$levee];
    }

    public function limitCases(int $sessionId): array
    {
        $threshold = $this->repository->threshold($sessionId);
        if ($threshold === null) {
            throw new DomainException('Le seuil de réussite doit être fixé.');
        }
        return [
            'seuil_reussite' => $threshold,
            'cas_limites' => $this->repository->getLimitCases($sessionId, $threshold)
        ];
    }

    public function arbitrate(
        int $deliberationId,
        int $candidateId,
        string $oldSens,
        string $newSens,
        string $motif,
        int $actorId,
        string $ip = '0.0.0.0'
    ): array {
        $oldSens = strtoupper(trim($oldSens));
        $newSens = strtoupper(trim($newSens));
        $motif = trim($motif);
        if (!in_array($oldSens, ['ADMIS', 'NON_ADMIS', 'LISTE_ATTENTE'], true)
            || !in_array($newSens, ['ADMIS', 'NON_ADMIS', 'LISTE_ATTENTE'], true)) {
            throw new InvalidArgumentException('Décision d’arbitrage invalide.');
        }
        if ($motif === '') {
            throw new InvalidArgumentException('Le motif d’arbitrage est obligatoire.');
        }
        $this->repository->arbitration(
            $deliberationId,
            $candidateId,
            $oldSens,
            $newSens,
            $motif,
            $actorId
        );
        $this->auditService->record(
            $actorId,
            'DELIBERATION',
            'ARBITRAGE',
            ['ancien_sens' => $oldSens],
            ['nouveau_sens' => $newSens],
            'Arbitrage enregistré.',
            $ip
        );
        return [
            'id_deliberation' => $deliberationId,
            'id_candidature' => $candidateId,
            'nouveau_sens' => $newSens
        ];
    }

    public function produceDecisions(
        int $sessionId,
        int $deliberationId,
        int $actorId,
        string $ip
    ): array {
        $threshold = $this->repository->threshold($sessionId);
        if ($threshold === null) {
            throw new DomainException('Le seuil de réussite doit être fixé.');
        }
        $candidates = $this->repository->provisionalCandidates($sessionId);
        $produced = 0;
        foreach ($candidates as $candidate) {
            $dossierId = (int) ($candidate['id_dossier'] ?? 0);
            $average = $dossierId > 0
                ? $this->repository->averageForCandidate($dossierId)
                : null;
            $sens = 'LISTE_ATTENTE';
            $motif = 'Décision produite après consolidation.';
            if ($average !== null) {
                $sens = $average >= $threshold ? 'ADMIS' : 'NON_ADMIS';
                $motif = 'Décision produite selon le seuil de réussite et la moyenne consolidée.';
            }
            $this->repository->produceDecision(
                $deliberationId,
                (int) $candidate['id_candidature'],
                $sens,
                $motif
            );
            $produced++;
        }
        $this->auditService->record(
            $actorId,
            'DELIBERATION',
            'PRODUCTION_DECISIONS',
            null,
            ['id_session' => $sessionId, 'nombre' => $produced],
            'Décisions d’admission produites.',
            $ip
        );
        return ['nombre' => $produced];
    }
}
