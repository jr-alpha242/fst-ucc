<?php

namespace FstUcc\Backend\Database;

use PDO;
use RuntimeException;
use Throwable;

class MigrationRunner
{
    private PDO $connection;
    private string $migrationDirectory;

    public function __construct(PDO $connection, string $migrationDirectory)
    {
        $this->connection = $connection;
        $this->migrationDirectory = rtrim($migrationDirectory, DIRECTORY_SEPARATOR);

        if (!is_dir($this->migrationDirectory)) {
            throw new RuntimeException(
                "Dossier de migrations introuvable : {$this->migrationDirectory}"
            );
        }
    }

    /**
     * Crée la table qui conserve l'historique des migrations.
     */
    private function createHistoryTable(): void
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL UNIQUE,
                checksum CHAR(64) NOT NULL,
                executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB
        ";

        $this->connection->exec($sql);
    }

    /**
     * Retourne les fichiers SQL dans l'ordre alphabétique.
     */
    private function getMigrationFiles(): array
    {
        $files = glob($this->migrationDirectory . DIRECTORY_SEPARATOR . '*.sql');

        if ($files === false) {
            throw new RuntimeException("Impossible de lire les migrations.");
        }

        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Vérifie que les tables et déclencheurs attendus existent.
     */
    private function verifySchema(
        array $expectedTables,
        array $expectedTriggers = []
    ): void {
        $actualTables = $this->connection
            ->query("SHOW TABLES")
            ->fetchAll(PDO::FETCH_COLUMN);

        foreach ($expectedTables as $table) {
            if (!in_array($table, $actualTables, true)) {
                throw new RuntimeException(
                    "Table manquante : {$table}. Baseline annulée."
                );
            }
        }

        if (!empty($expectedTriggers)) {
            $actualTriggers = $this->connection
                ->query("SHOW TRIGGERS")
                ->fetchAll(PDO::FETCH_COLUMN, 0);

            foreach ($expectedTriggers as $trigger) {
                if (!in_array($trigger, $actualTriggers, true)) {
                    throw new RuntimeException(
                        "Déclencheur manquant : {$trigger}. Baseline annulée."
                    );
                }
            }
        }
    }

    /**
     * Enregistre une migration déjà exécutée manuellement.
     * Aucune instruction du fichier SQL n'est exécutée.
     */
    public function registerBaseline(
        string $migrationFilename,
        array $expectedTables,
        array $expectedTriggers = []
    ): void {
        $this->createHistoryTable();

        $migrationPath = $this->migrationDirectory
            . DIRECTORY_SEPARATOR
            . $migrationFilename;

        if (!is_file($migrationPath)) {
            throw new RuntimeException(
                "Fichier de migration introuvable : {$migrationFilename}"
            );
        }

        $this->verifySchema($expectedTables, $expectedTriggers);

        $checksum = hash_file('sha256', $migrationPath);

        $statement = $this->connection->prepare(
            "SELECT checksum FROM schema_migrations WHERE migration = :migration"
        );

        $statement->execute(['migration' => $migrationFilename]);

        $existingChecksum = $statement->fetchColumn();

        if ($existingChecksum !== false) {
            if ($existingChecksum !== $checksum) {
                throw new RuntimeException(
                    "Le contenu de la migration {$migrationFilename} a changé."
                );
            }

            echo "{$migrationFilename} : déjà enregistrée." . PHP_EOL;
            return;
        }

        $insert = $this->connection->prepare(
            "INSERT INTO schema_migrations (migration, checksum)
             VALUES (:migration, :checksum)"
        );

        $insert->execute([
            'migration' => $migrationFilename,
            'checksum' => $checksum
        ]);

        echo "{$migrationFilename} : baseline enregistrée." . PHP_EOL;
    }

    /**
     * Affiche l'état des migrations.
     */
    public function status(): void
    {
        $this->createHistoryTable();

        $statement = $this->connection->query(
            "SELECT migration, checksum, executed_at
             FROM schema_migrations
             ORDER BY migration"
        );

        $applied = [];

        foreach ($statement->fetchAll() as $row) {
            $applied[$row['migration']] = $row;
        }

        foreach ($this->getMigrationFiles() as $file) {
            $filename = basename($file);

            if (isset($applied[$filename])) {
                $checksum = hash_file('sha256', $file);

                if ($checksum !== $applied[$filename]['checksum']) {
                    echo "[MODIFIÉE] {$filename}" . PHP_EOL;
                } else {
                    echo "[APPLIQUÉE] {$filename}" . PHP_EOL;
                }
            } else {
                echo "[EN ATTENTE] {$filename}" . PHP_EOL;
            }
        }
    }

    /**
     * Exécute les migrations non encore enregistrées.
     */
    public function migrate(): void
    {
        $this->createHistoryTable();

        $statement = $this->connection->prepare(
            "SELECT checksum FROM schema_migrations WHERE migration = :migration"
        );

        foreach ($this->getMigrationFiles() as $file) {
            $filename = basename($file);
            $checksum = hash_file('sha256', $file);

            $statement->execute(['migration' => $filename]);
            $existingChecksum = $statement->fetchColumn();

            if ($existingChecksum !== false) {
                if ($existingChecksum !== $checksum) {
                    throw new RuntimeException(
                        "Le contenu de la migration {$filename} a changé."
                    );
                }

                echo "[IGNORÉE] {$filename} : déjà appliquée." . PHP_EOL;
                continue;
            }

            $sql = file_get_contents($file);

            if ($sql === false) {
                throw new RuntimeException(
                    "Impossible de lire la migration {$filename}."
                );
            }

            $statements = SqlStatementParser::split($sql);

            try {
                foreach ($statements as $sqlStatement) {
                    $this->connection->exec($sqlStatement);
                }

                $insert = $this->connection->prepare(
                    "INSERT INTO schema_migrations (migration, checksum)
                     VALUES (:migration, :checksum)"
                );

                $insert->execute([
                    'migration' => $filename,
                    'checksum' => $checksum
                ]);

                echo "[APPLIQUÉE] {$filename}" . PHP_EOL;
            } catch (Throwable $exception) {
                throw new RuntimeException(
                    "Échec de la migration {$filename} : "
                    . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }
}