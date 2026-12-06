<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Deliberation\Repositories;

use PDO;

final class DeliberationRepository
{
    public function __construct(
        private readonly PDO $database,
        private readonly ?PDO $evaluationDatabase = null
    ) {}

    public function setThreshold(int $sessionId, float $threshold): void
    {
        $statement = $this->database->prepare(
            'UPDATE sessions_admission SET seuil_reussite = :threshold WHERE id_session = :session'
        );
        $statement->execute(['threshold' => $threshold, 'session' => $sessionId]);
    }

    public function threshold(int $sessionId): ?float
    {
        $statement = $this->database->prepare(
            'SELECT seuil_reussite FROM sessions_admission WHERE id_session = :session'
        );
        $statement->execute(['session' => $sessionId]);
        $value = $statement->fetchColumn();
        return $value === false || $value === null ? null : (float) $value;
    }

    public function provisionalCandidates(int $sessionId): array
    {
        $statement = $this->database->prepare(
            "SELECT c.id_candidature,c.numero_candidature,ca.nom,ca.prenom,
                    f.libelle AS filiere,c.etat_workflow,
                    dc.id_dossier
             FROM candidatures c
             INNER JOIN candidats ca ON ca.id_candidat=c.id_candidat
             INNER JOIN filieres f ON f.id_filiere=c.id_filiere
             LEFT JOIN dossiers_candidature dc ON dc.id_candidature=c.id_candidature
             WHERE c.id_session=:session
               AND c.etat_workflow='ELIGIBLE'
             ORDER BY ca.nom,ca.prenom"
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function arbitrationExists(int $deliberationId, int $candidateId): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1 FROM arbitrages_deliberation
             WHERE id_deliberation=:deliberation AND id_candidature=:candidate LIMIT 1'
        );
        $statement->execute(['deliberation' => $deliberationId, 'candidate' => $candidateId]);
        return $statement->fetchColumn() !== false;
    }

    public function findOrCreateDeliberation(int $sessionId, int $commissionId, float $threshold): int
    {
        $statement = $this->database->prepare(
            'SELECT id_deliberation FROM deliberations
             WHERE id_session=:session AND statut_cloture=0 LIMIT 1'
        );
        $statement->execute(['session' => $sessionId]);
        $id = $statement->fetchColumn();
        if ($id !== false) return (int) $id;

        $commission = $this->database->prepare(
            'SELECT id_commission
             FROM commissions_admission
             WHERE id_commission=:commission
             LIMIT 1'
        );
        $commission->execute(['commission' => $commissionId]);
        $validCommission = $commission->fetchColumn();
        if ($validCommission === false) {
            $commission = $this->database->query(
                'SELECT id_commission
                 FROM commissions_admission
                 ORDER BY id_commission ASC
                 LIMIT 1'
            );
            $validCommission = $commission->fetchColumn();
        }
        if ($validCommission === false) {
            $commission = $this->database->prepare(
                'INSERT INTO commissions_admission
                 (membres,date_seance)
                 VALUES (:membres,CURRENT_DATE)'
            );
            $commission->execute([
                'membres' => '[]'
            ]);
            $validCommission = (int) $this->database->lastInsertId();
        }
        $commissionId = (int) $validCommission;

        $insert = $this->database->prepare(
            'INSERT INTO deliberations
             (date_deliberation,statut_cloture,proces_verbal,seuil_applique,id_commission,id_session)
             VALUES (CURRENT_DATE,0,NULL,:threshold,:commission,:session)'
        );
        $insert->execute([
            'threshold' => $threshold,
            'commission' => $commissionId,
            'session' => $sessionId
        ]);
        return (int) $this->database->lastInsertId();
    }

    public function arbitrate(int $deliberationId, int $candidateId, string $old, string $new, string $motif, int $actorId): void
    {
        $statement = $this->database->prepare(
            'INSERT INTO arbitrages_deliberation
             (id_deliberation,id_candidature,ancien_sens,nouveau_sens,motif,id_utilisateur)
             VALUES (:deliberation,:candidate,:old,:new,:motif,:actor)'
        );
        $statement->execute([
            'deliberation' => $deliberationId,
            'candidate' => $candidateId,
            'old' => $old,
            'new' => $new,
            'motif' => $motif,
            'actor' => $actorId
        ]);
    }

    public function close(int $sessionId, int $deliberationId, int $actorId): void
    {
        $this->database->beginTransaction();
        try {
            $check = $this->database->prepare(
                'SELECT id_cloture FROM clotures_deliberation WHERE id_session=:session'
            );
            $check->execute(['session' => $sessionId]);
            if ($check->fetchColumn() !== false) {
                throw new \DomainException('Cette session est déjà clôturée.');
            }
            $close = $this->database->prepare(
                'INSERT INTO clotures_deliberation
                 (id_session,id_deliberation,id_utilisateur,date_cloture,statut)
                 VALUES (:session,:deliberation,:actor,CURRENT_TIMESTAMP,"CLOTUREE")'
            );
            $close->execute([
                'session' => $sessionId,
                'deliberation' => $deliberationId,
                'actor' => $actorId
            ]);
            $update = $this->database->prepare(
                'UPDATE deliberations SET statut_cloture=1 WHERE id_deliberation=:deliberation'
            );
            $update->execute(['deliberation' => $deliberationId]);
            $this->database->commit();
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) $this->database->rollBack();
            throw $exception;
        }
    }

    public function produceDecision(int $deliberationId, int $candidateId, string $sens, ?string $motif): void
    {
        $existing = $this->database->prepare(
            'SELECT 1 FROM decisions_admission
             WHERE id_candidature=:candidate LIMIT 1'
        );
        $existing->execute(['candidate' => $candidateId]);
        if ($existing->fetchColumn() !== false) {
            throw new \DomainException(
                'Une décision existe déjà pour ce candidat.'
            );
        }
        $statement = $this->database->prepare(
            'INSERT INTO decisions_admission
             (sens,date_decision,motif,id_deliberation,id_candidature)
             VALUES (:sens,CURRENT_DATE,:motif,:deliberation,:candidate)'
        );
        $statement->execute([
            'sens' => $sens,
            'motif' => $motif,
            'deliberation' => $deliberationId,
            'candidate' => $candidateId
        ]);
    }

    public function findCandidateMapping(int $dossierId, int $sessionId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT c.id_candidature
             FROM dossiers_candidature dc
             INNER JOIN candidatures c ON c.id_candidature = dc.id_candidature
             WHERE dc.id_dossier = :dossier
               AND c.id_session = :session
             LIMIT 1'
        );
        $statement->execute([
            'dossier' => $dossierId,
            'session' => $sessionId
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function recordLevee(
        int $sessionId,
        int $candidateId,
        int $dossierId,
        string $anonymat,
        int $actorId
    ): void {
        $statement = $this->database->prepare(
            'INSERT IGNORE INTO levee_anonymat_session
             (id_session,id_candidature,id_dossier,numero_anonymat,id_utilisateur)
             VALUES (:session,:candidate,:dossier,:anonymat,:actor)'
        );
        $statement->execute([
            'session' => $sessionId,
            'candidate' => $candidateId,
            'dossier' => $dossierId,
            'anonymat' => $anonymat,
            'actor' => $actorId
        ]);
    }

    public function markAnonymatLevee(int $sessionId, int $count): void
    {
        $statement = $this->database->prepare(
            'UPDATE clotures_deliberation
             SET anonymat_leve=1,
                 date_levee_anonymat=CURRENT_TIMESTAMP,
                 nombre_correspondances_levees=:count
             WHERE id_session=:session'
        );
        $statement->execute([
            'count' => $count,
            'session' => $sessionId
        ]);
    }

    public function arbitration(
        int $deliberationId,
        int $candidateId,
        string $old,
        string $new,
        string $motif,
        int $actorId
    ): void {
        if ($this->arbitrationExists($deliberationId, $candidateId)) {
            throw new \DomainException('Cet arbitrage existe déjà pour ce candidat.');
        }
        $this->arbitrate(
            $deliberationId,
            $candidateId,
            $old,
            $new,
            $motif,
            $actorId
        );
    }

    public function isConsolidated(int $sessionId): bool
    {
        if ($this->evaluationDatabase === null) {
            return false;
        }
        $statement = $this->evaluationDatabase->prepare(
            "SELECT 1
             FROM consolidation_evaluation
             WHERE session_id=:session
               AND statut='CONSOLIDE'
             LIMIT 1"
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchColumn() !== false;
    }

    public function averageForCandidate(int $dossierId): ?float
    {
        if ($this->evaluationDatabase === null) {
            return null;
        }
        $statement = $this->evaluationDatabase->prepare(
            "SELECT AVG(n.valeur)
             FROM copies_examen c
             LEFT JOIN notes n ON n.id_copie=c.id_copie
             WHERE c.id_copie_source=:dossier"
        );
        $statement->execute(['dossier' => $dossierId]);
        $value = $statement->fetchColumn();
        return $value === false || $value === null ? null : (float) $value;
    }

    public function getLimitCases(int $sessionId, float $threshold): array
    {
        $statement = $this->database->prepare(
            "SELECT c.id_candidature,c.numero_candidature,
                    ca.nom,ca.prenom,f.libelle AS filiere
             FROM candidatures c
             INNER JOIN candidats ca ON ca.id_candidat=c.id_candidat
             INNER JOIN filieres f ON f.id_filiere=c.id_filiere
             WHERE c.id_session=:session
               AND c.etat_workflow='ELIGIBLE'
             ORDER BY ca.nom,ca.prenom"
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
