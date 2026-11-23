<?php

namespace FstUcc\Backend\Core;

use PDO;
use PDOStatement;
use LogicException;

abstract class BaseRepository
{
    /**
     * Connexion PDO utilisée par le repository.
     */
    protected PDO $database;

    /**
     * Initialise le repository avec une connexion PDO.
     */
    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    /**
     * Prépare et exécute une requête SQL.
     */
    protected function execute(
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    /**
     * Récupère plusieurs enregistrements.
     */
    protected function fetchAll(
        string $sql,
        array $parameters = []
    ): array {
        return $this->execute($sql, $parameters)->fetchAll();
    }

    /**
     * Récupère un seul enregistrement.
     *
     * Retourne null si aucun résultat n'est trouvé.
     */
    protected function fetchOne(
        string $sql,
        array $parameters = []
    ): ?array {
        $result = $this->execute($sql, $parameters)->fetch();

        return $result === false ? null : $result;
    }

    /**
     * Exécute une requête de modification.
     *
     * Retourne le nombre de lignes affectées.
     */
    protected function executeStatement(
        string $sql,
        array $parameters = []
    ): int {
        return $this->execute($sql, $parameters)->rowCount();
    }

    /**
     * Retourne l'identifiant du dernier enregistrement inséré.
     */
    protected function lastInsertId(): string
    {
        return $this->database->lastInsertId();
    }

    /**
     * Démarre une transaction SQL.
     */
    protected function beginTransaction(): void
    {
        if ($this->database->inTransaction()) {
            throw new LogicException(
                'Une transaction est déjà en cours.'
            );
        }

        $this->database->beginTransaction();
    }

    /**
     * Valide la transaction en cours.
     */
    protected function commit(): void
    {
        if (!$this->database->inTransaction()) {
            throw new LogicException(
                'Aucune transaction à valider.'
            );
        }

        $this->database->commit();
    }

    /**
     * Annule la transaction en cours.
     */
    protected function rollback(): void
    {
        if ($this->database->inTransaction()) {
            $this->database->rollBack();
        }
    }
}