<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Evaluation\Repositories;

use PDO;

final class EvaluationRepository
{
    public function __construct(
        private readonly PDO $evaluation,
        private readonly PDO $metier
    ) {
    }

    public function eligibleDossiers(int $sessionId): array
    {
        $statement = $this->metier->prepare(
            "SELECT c.id_candidature, c.id_filiere, c.id_session,
                    dc.id_dossier, dc.numero_dossier
             FROM candidatures c
             INNER JOIN dossiers_candidature dc
               ON dc.id_candidature = c.id_candidature
             WHERE c.id_session = :session
               AND c.etat_workflow = 'ELIGIBLE'
             ORDER BY c.id_candidature ASC"
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createAnonymat(
        int $sessionId,
        int $dossierId,
        ?int $convocationId,
        int $matterId,
        string $anonymat,
        string $encryptedConvocation,
        string $encryptedAnonymat
    ): int {
        $copy = $this->evaluation->prepare(
            "INSERT IGNORE INTO copies_examen
              (numero_anonymat, id_matiere, id_copie_source,
               statut_correction)
             VALUES (:anonymat, :matter, :dossier, 'A_CORRIGER')"
        );
        $copy->execute([
            'anonymat' => $anonymat,
            'matter' => $matterId,
            'dossier' => $dossierId
        ]);
        $copyId = (int) $this->evaluation->lastInsertId();
        if ($copyId <= 0) {
            $existing = $this->evaluation->prepare(
                'SELECT id_copie FROM copies_examen WHERE numero_anonymat = :anonymat'
            );
            $existing->execute(['anonymat' => $anonymat]);
            $copyId = (int) $existing->fetchColumn();
        }

        $correspondence = $this->evaluation->prepare(
            "INSERT IGNORE INTO correspondance_anonymat
              (id_convocation, id_dossier,
               id_convocation_chiffre, numero_anonymat_chiffre)
             VALUES (:convocation, :dossier, :encrypted_convocation, :encrypted_anonymat)"
        );
        $correspondence->execute([
            'convocation' => $convocationId,
            'dossier' => $dossierId,
            'encrypted_convocation' => $encryptedConvocation,
            'encrypted_anonymat' => $encryptedAnonymat
        ]);
        return $copyId;
    }

    public function copiesForCorrector(int $correctorId, ?string $search = null): array
    {
        $sql = "SELECT c.id_copie, c.numero_anonymat, c.id_matiere,
                       c.statut_correction, c.date_correction,
                       n.valeur, n.bareme
                FROM copies_examen c
                LEFT JOIN notes n ON n.id_copie = c.id_copie
                WHERE c.id_correcteur = :corrector";
        $params = ['corrector' => $correctorId];
        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND c.numero_anonymat LIKE :search';
            $params['search'] = '%' . trim($search) . '%';
        }
        $sql .= ' ORDER BY c.id_copie ASC';
        $statement = $this->evaluation->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findCopyForCorrector(int $correctorId, string $anonymat): ?array
    {
        $statement = $this->evaluation->prepare(
            "SELECT c.id_copie, c.numero_anonymat, c.id_matiere,
                    c.statut_correction, c.date_correction,
                    n.valeur, n.bareme
             FROM copies_examen c
             LEFT JOIN notes n ON n.id_copie = c.id_copie
             WHERE c.id_correcteur = :corrector
               AND c.numero_anonymat = :anonymat
             LIMIT 1"
        );
        $statement->execute([
            'corrector' => $correctorId,
            'anonymat' => strtoupper(trim($anonymat))
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function assignCopies(int $correctorId, int $matterId, int $limit): int
    {
        $statement = $this->evaluation->prepare(
            "UPDATE copies_examen
             SET id_correcteur = :corrector,
                 statut_correction = 'A_CORRIGER',
                 date_assignment = CURRENT_TIMESTAMP
             WHERE id_matiere = :matter
               AND id_correcteur IS NULL
             LIMIT " . max(1, $limit)
        );
        $statement->execute([
            'corrector' => $correctorId,
            'matter' => $matterId
        ]);
        return $statement->rowCount();
    }

    public function saveNote(
        int $copyId,
        int $correctorId,
        float $value,
        float $scale
    ): void {
        $this->evaluation->beginTransaction();
        try {
            $owned = $this->evaluation->prepare(
                'SELECT 1 FROM copies_examen
                 WHERE id_copie = :copy
                   AND id_correcteur = :corrector'
            );
            $owned->execute([
                'copy' => $copyId,
                'corrector' => $correctorId
            ]);
            if ($owned->fetchColumn() === false) {
                throw new \DomainException('Copie non attribuée à ce correcteur.');
            }

            $old = $this->evaluation->prepare(
                'SELECT valeur, bareme FROM notes WHERE id_copie = :copy'
            );
            $old->execute(['copy' => $copyId]);
            $oldRow = $old->fetch(PDO::FETCH_ASSOC);

            $note = $this->evaluation->prepare(
                "INSERT INTO notes (valeur, bareme, id_copie)
                 VALUES (:value, :scale, :copy)
                 ON DUPLICATE KEY UPDATE
                   valeur = VALUES(valeur),
                   bareme = VALUES(bareme)"
            );
            $note->execute([
                'value' => $value,
                'scale' => $scale,
                'copy' => $copyId
            ]);

            $history = $this->evaluation->prepare(
                "INSERT INTO historique_notes
                  (id_copie, id_correcteur, ancienne_valeur,
                   nouvelle_valeur, bareme)
                 VALUES (:copy, :corrector, :old, :new, :scale)"
            );
            $history->execute([
                'copy' => $copyId,
                'corrector' => $correctorId,
                'old' => $oldRow['valeur'] ?? null,
                'new' => $value,
                'scale' => $scale
            ]);

            $update = $this->evaluation->prepare(
                "UPDATE copies_examen
                 SET statut_correction = 'CORRIGE',
                     date_correction = CURRENT_DATE,
                     date_derniere_modification = CURRENT_TIMESTAMP
                 WHERE id_copie = :copy"
            );
            $update->execute(['copy' => $copyId]);
            $this->evaluation->commit();
        } catch (\Throwable $exception) {
            if ($this->evaluation->inTransaction()) {
                $this->evaluation->rollBack();
            }
            throw $exception;
        }
    }

    public function coherence(int $sessionId): array
    {
        $dossierStatement = $this->metier->prepare(
            "SELECT dc.id_dossier
             FROM dossiers_candidature dc
             INNER JOIN candidatures c ON c.id_candidature = dc.id_candidature
             WHERE c.id_session = :session"
        );
        $dossierStatement->execute(['session' => $sessionId]);
        $dossierIds = array_map(
            static fn(array $row): int => (int) $row['id_dossier'],
            $dossierStatement->fetchAll(PDO::FETCH_ASSOC)
        );
        if ($dossierIds === []) {
            return [
                'session_id' => $sessionId,
                'nombre_copies' => 0,
                'nombre_notes' => 0,
                'anomalies' => []
            ];
        }
        $placeholders = implode(
            ',',
            array_fill(0, count($dossierIds), '?')
        );
        $statement = $this->evaluation->prepare(
            "SELECT c.id_copie, c.numero_anonymat, c.statut_correction,
                    c.id_matiere, n.valeur, n.bareme
             FROM copies_examen c
             LEFT JOIN notes n ON n.id_copie = c.id_copie
             WHERE c.id_copie_source IN (
                SELECT id_dossier FROM correspondance_anonymat
                WHERE id_dossier IN ({$placeholders})
             )
             ORDER BY c.id_copie ASC"
        );
        $statement->execute($dossierIds);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $anomalies = [];
        foreach ($rows as $row) {
            if (($row['valeur'] ?? null) === null) {
                $anomalies[] = [
                    'numero_anonymat' => $row['numero_anonymat'],
                    'type' => 'NOTE_MANQUANTE'
                ];
            } elseif (
                (float) $row['valeur'] < 0
                || (float) $row['valeur'] > (float) $row['bareme']
            ) {
                $anomalies[] = [
                    'numero_anonymat' => $row['numero_anonymat'],
                    'type' => 'NOTE_HORS_BAREME'
                ];
            }
        }
        return [
            'session_id' => $sessionId,
            'nombre_copies' => count($rows),
            'nombre_notes' => count(array_filter(
                $rows,
                static fn(array $row): bool => $row['valeur'] !== null
            )),
            'anomalies' => $anomalies
        ];
    }

    public function consolidate(int $sessionId, int $actorId): array
    {
        $coherence = $this->coherence($sessionId);
        if ($coherence['anomalies'] !== []) {
            throw new \DomainException(
                'La consolidation est impossible: anomalies de notes non résolues.'
            );
        }
        $existing = $this->evaluation->prepare(
            'SELECT id_consolidation FROM consolidation_evaluation
             WHERE session_id = :session'
        );
        $existing->execute(['session' => $sessionId]);
        if ($existing->fetchColumn() !== false) {
            throw new \DomainException('Cette session est déjà consolidée.');
        }

        $this->evaluation->beginTransaction();
        try {
            $dossierStatement = $this->metier->prepare(
                "SELECT dc.id_dossier
                 FROM dossiers_candidature dc
                 INNER JOIN candidatures c ON c.id_candidature=dc.id_candidature
                 WHERE c.id_session=:session"
            );
            $dossierStatement->execute(['session' => $sessionId]);
            $dossierIds = array_map(
                static fn(array $row): int => (int) $row['id_dossier'],
                $dossierStatement->fetchAll(PDO::FETCH_ASSOC)
            );
            $mean = 0.0;
            if ($dossierIds !== []) {
                $placeholders = implode(',', array_fill(0, count($dossierIds), '?'));
                $average = $this->evaluation->prepare(
                    "SELECT AVG(n.valeur)
                     FROM notes n
                     INNER JOIN copies_examen c ON c.id_copie=n.id_copie
                     WHERE c.id_copie_source IN ({$placeholders})"
                );
                $average->execute($dossierIds);
                $mean = (float) ($average->fetchColumn() ?: 0);
            }
            $result = $this->evaluation->prepare(
                'INSERT INTO resultats_evaluation
                  (note_consolidee, session_id)
                 VALUES (:mean, :session)'
            );
            $result->execute([
                'mean' => $mean,
                'session' => $sessionId
            ]);
            $consolidation = $this->evaluation->prepare(
                "INSERT INTO consolidation_evaluation
                  (session_id, id_utilisateur, statut,
                   nombre_copies, nombre_notes)
                 VALUES (:session, :actor, 'CONSOLIDE',
                         :copies, :notes)"
            );
            $consolidation->execute([
                'session' => $sessionId,
                'actor' => $actorId,
                'copies' => $coherence['nombre_copies'],
                'notes' => $coherence['nombre_notes']
            ]);
            $this->evaluation->commit();
            return [
                'session_id' => $sessionId,
                'note_consolidee' => $mean,
                'nombre_copies' => $coherence['nombre_copies']
            ];
        } catch (\Throwable $exception) {
            if ($this->evaluation->inTransaction()) {
                $this->evaluation->rollBack();
            }
            throw $exception;
        }
    }
}
