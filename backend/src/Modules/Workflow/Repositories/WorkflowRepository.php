<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Workflow\Repositories;

use PDO;

final class WorkflowRepository
{
    public function __construct(
        private readonly PDO $database
    ) {
    }

    public function findStateForUpdate(int $candidatureId): ?string
    {
        $statement = $this->database->prepare("
            SELECT etat_workflow
            FROM candidatures
            WHERE id_candidature = :id
            FOR UPDATE
        ");

        $statement->execute(['id' => $candidatureId]);

        $state = $statement->fetchColumn();

        return $state === false ? null : (string) $state;
    }

    public function updateState(
        int $candidatureId,
        string $newState
    ): void {
        $statement = $this->database->prepare("
            UPDATE candidatures
            SET etat_workflow = :new_state
            WHERE id_candidature = :id
        ");

        $statement->execute([
            'new_state' => $newState,
            'id' => $candidatureId
        ]);

        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException(
                'La modification de l’état de la candidature a échoué.'
            );
        }
    }

    public function emitBusinessEvent(
        int $candidatureId,
        ?int $actorId,
        string $eventCode,
        array $payload
    ): void {
        $statement = $this->database->prepare(
            'INSERT INTO evenements_metier
             (id_candidature, id_utilisateur, code_evenement, donnees)
             VALUES (:candidature, :actor, :event, :payload)'
        );
        $statement->execute([
            'candidature' => $candidatureId,
            'actor' => $actorId,
            'event' => $eventCode,
            'payload' => json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            )
        ]);
    }

    public function recordStateHistory(
        int $candidatureId,
        ?int $actorId,
        string $oldState,
        string $newState,
        ?string $reason = null
    ): void {
        $statement = $this->database->prepare(
            'INSERT INTO historique_etats_candidature
             (id_candidature, ancien_etat, nouvel_etat, id_utilisateur, motif)
             VALUES (:candidature, :old_state, :new_state, :actor, :reason)'
        );
        $statement->execute([
            'candidature' => $candidatureId,
            'old_state' => $oldState,
            'new_state' => $newState,
            'actor' => $actorId,
            'reason' => $reason
        ]);
    }
}
