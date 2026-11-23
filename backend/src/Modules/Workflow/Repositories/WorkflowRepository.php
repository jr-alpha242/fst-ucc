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
}
