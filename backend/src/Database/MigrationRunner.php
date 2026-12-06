<?php

namespace FstUcc\Backend\Database;

use PDO;
use RuntimeException;
use Throwable;

class MigrationRunner
{
    private PDO $connection;
    private string $migrationRoot;
    private array $migrationFiles;
    private string $legacySchemaName;
    private string $connectionSchemaName;

    public function __construct(
        PDO $connection,
        string $migrationRoot,
        array $migrationFiles,
        string $legacySchemaName
    ) {
        $this->connection = $connection;

        $migrationRoot = realpath($migrationRoot);
        if ($migrationRoot === false) {
            throw new RuntimeException(
                'Dossier racine des migrations introuvable.'
            );
        }
        $this->migrationRoot = rtrim(
            $migrationRoot,
            DIRECTORY_SEPARATOR
        );

        $connectionSchemaName = $this->connection
            ->query('SELECT DATABASE()')
            ->fetchColumn();

        if (
            !is_string($connectionSchemaName)
            || !preg_match('/\A[a-zA-Z0-9_]+\z/', $connectionSchemaName)
        ) {
            throw new RuntimeException(
                'La connexion PDO doit cibler une base de données.'
            );
        }

        $schemaRole = str_starts_with($legacySchemaName, 'app_')
            ? substr($legacySchemaName, 4)
            : $legacySchemaName;

        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $legacySchemaName)) {
            throw new RuntimeException(
                'Le nom historique de la base est invalide.'
            );
        }

        if (
            preg_match(
                '/(?:^|_)' . preg_quote($schemaRole, '/') . '(?:_|$)/i',
                $connectionSchemaName
            ) !== 1
        ) {
            throw new RuntimeException(
                "La connexion PDO ne cible pas un schéma de type {$schemaRole}."
            );
        }

        $this->connectionSchemaName = $connectionSchemaName;
        $this->legacySchemaName = $legacySchemaName;
        $this->migrationFiles = [];
        $seenMigrationIds = [];

        foreach ($migrationFiles as $relativePath) {
            if (
                !is_string($relativePath)
                || $relativePath === ''
                || str_contains($relativePath, '..')
            ) {
                throw new RuntimeException(
                    'Chemin de migration invalide.'
                );
            }

            $path = $this->migrationRoot
                . DIRECTORY_SEPARATOR
                . str_replace(
                    ['/', '\\'],
                    DIRECTORY_SEPARATOR,
                    $relativePath
                );
            $resolvedPath = realpath($path);
            $rootPrefix = $this->migrationRoot . DIRECTORY_SEPARATOR;

            if (
                $resolvedPath === false
                || !is_file($resolvedPath)
                || !str_starts_with($resolvedPath, $rootPrefix)
            ) {
                throw new RuntimeException(
                    "Fichier de migration introuvable ou hors du dossier autorisé : {$relativePath}"
                );
            }

            $migrationId = basename($resolvedPath);
            if (isset($seenMigrationIds[$migrationId])) {
                throw new RuntimeException(
                    "Identifiant de migration dupliqué : {$migrationId}"
                );
            }

            $seenMigrationIds[$migrationId] = true;
            $this->migrationFiles[] = [
                'id' => $migrationId,
                'path' => $resolvedPath
            ];
        }

        if ($this->migrationFiles === []) {
            throw new RuntimeException(
                'Aucune migration n’a été configurée.'
            );
        }
    }

    private function createHistoryTable(): void
    {
        $this->connection->exec(
            "CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL UNIQUE,
                checksum CHAR(64) NOT NULL,
                executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB"
        );
    }

    private function historyTableExists(): bool
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*)
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name = 'schema_migrations'"
        );
        $statement->execute();

        return (int) $statement->fetchColumn() > 0;
    }

    private function columnInfo(string $table, string $column): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT
                data_type AS data_type,
                character_maximum_length AS character_maximum_length,
                is_nullable AS is_nullable,
                column_type AS column_type,
                column_default AS column_default,
                extra AS extra,
                ordinal_position AS ordinal_position,
                character_set_name AS character_set_name,
                collation_name AS collation_name
             FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = :table
               AND column_name = :column'
        );
        $statement->execute([
            'table' => $table,
            'column' => $column
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->connection->prepare(
            'SELECT COUNT(*)
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name = :table'
        );
        $statement->execute(['table' => $table]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function indexMatches(
        string $table,
        string $index,
        array $expectedColumns,
        bool $unique
    ): bool {
        $statement = $this->connection->prepare(
            'SELECT column_name, non_unique, index_type, sub_part
             FROM information_schema.statistics
             WHERE table_schema = DATABASE()
               AND table_name = :table
               AND index_name = :index
             ORDER BY seq_in_index'
        );
        $statement->execute([
            'table' => $table,
            'index' => $index
        ]);
        $rows = $statement->fetchAll(PDO::FETCH_NUM);

        if (count($rows) !== count($expectedColumns)) {
            return false;
        }

        foreach ($rows as $position => $row) {
            if (
                $row[0] !== $expectedColumns[$position]
                || (int) $row[1] !== ($unique ? 0 : 1)
                || $row[2] !== 'BTREE'
                || $row[3] !== null
            ) {
                return false;
            }
        }

        return true;
    }

    private function enumValues(string $columnType): array
    {
        if (!str_starts_with(strtolower($columnType), 'enum(')) {
            return [];
        }

        $values = str_getcsv(
            substr($columnType, 5, -1),
            ',',
            "'",
            '\\'
        );

        return array_map(
            static fn(string $value): string => trim($value),
            $values
        );
    }

    private function tableOptions(string $table): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT engine, table_collation
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name = :table'
        );
        $statement->execute(['table' => $table]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function schemaSnapshot(string $table): ?array
    {
        $options = $this->tableOptions($table);
        if ($options === null) {
            return null;
        }

        $columnsStatement = $this->connection->prepare(
            'SELECT
                column_name,
                ordinal_position,
                column_type,
                is_nullable,
                column_default,
                extra,
                character_set_name,
                collation_name
             FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = :table
             ORDER BY ordinal_position'
        );
        $columnsStatement->execute(['table' => $table]);
        $columns = [];
        foreach ($columnsStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $columns[$row['column_name']] = [
                'ordinal_position' => (int) $row['ordinal_position'],
                'column_type' => $row['column_type'],
                'is_nullable' => $row['is_nullable'],
                'column_default' => $row['column_default'],
                'extra' => $row['extra'],
                'character_set_name' => $row['character_set_name'],
                'collation_name' => $row['collation_name']
            ];
        }
        ksort($columns);

        $indexesStatement = $this->connection->prepare(
            'SELECT
                index_name,
                non_unique,
                seq_in_index,
                column_name,
                sub_part,
                index_type
             FROM information_schema.statistics
             WHERE table_schema = DATABASE()
               AND table_name = :table
             ORDER BY index_name, seq_in_index'
        );
        $indexesStatement->execute(['table' => $table]);
        $indexes = [];
        foreach ($indexesStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $indexes[$row['index_name']][] = [
                'non_unique' => (int) $row['non_unique'],
                'seq_in_index' => (int) $row['seq_in_index'],
                'column_name' => $row['column_name'],
                'sub_part' => $row['sub_part'] === null
                    ? null
                    : (int) $row['sub_part'],
                'index_type' => $row['index_type']
            ];
        }
        ksort($indexes);

        $constraintsStatement = $this->connection->prepare(
            'SELECT
                tc.constraint_name,
                tc.constraint_type,
                kcu.ordinal_position,
                kcu.column_name,
                kcu.referenced_table_name,
                kcu.referenced_column_name,
                rc.delete_rule,
                rc.update_rule
             FROM information_schema.table_constraints tc
             LEFT JOIN information_schema.key_column_usage kcu
               ON kcu.constraint_schema = tc.constraint_schema
              AND kcu.table_name = tc.table_name
              AND kcu.constraint_name = tc.constraint_name
             LEFT JOIN information_schema.referential_constraints rc
               ON rc.constraint_schema = tc.constraint_schema
              AND rc.table_name = tc.table_name
              AND rc.constraint_name = tc.constraint_name
             WHERE tc.constraint_schema = DATABASE()
               AND tc.table_name = :table
             ORDER BY tc.constraint_name, kcu.ordinal_position'
        );
        $constraintsStatement->execute(['table' => $table]);
        $constraints = [];
        foreach ($constraintsStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $name = $row['constraint_name'];
            if (!isset($constraints[$name])) {
                $constraints[$name] = [
                    'constraint_type' => $row['constraint_type'],
                    'columns' => []
                ];
            }

            if ($row['column_name'] !== null) {
                $constraints[$name]['columns'][] = [
                    'ordinal_position' => (int) $row['ordinal_position'],
                    'column_name' => $row['column_name'],
                    'referenced_table_name' => $row['referenced_table_name'],
                    'referenced_column_name' => $row['referenced_column_name'],
                    'delete_rule' => $row['delete_rule'],
                    'update_rule' => $row['update_rule']
                ];
            }
        }
        ksort($constraints);

        return [
            'engine' => $options['engine'],
            'table_collation' => $options['table_collation'],
            'columns' => $columns,
            'indexes' => $indexes,
            'constraints' => $constraints
        ];
    }

    private function schemaDifferences(
        array $expected,
        array $actual,
        string $path = ''
    ): array {
        $differences = [];

        foreach ($expected as $key => $expectedValue) {
            $itemPath = $path === '' ? (string) $key : "{$path}.{$key}";
            if (!array_key_exists($key, $actual)) {
                $differences[] = "{$itemPath}: attendu "
                    . json_encode($expectedValue)
                    . ', absent';
                continue;
            }

            $actualValue = $actual[$key];
            if (is_array($expectedValue) && is_array($actualValue)) {
                array_push(
                    $differences,
                    ...$this->schemaDifferences(
                        $expectedValue,
                        $actualValue,
                        $itemPath
                    )
                );
            } elseif ($expectedValue !== $actualValue) {
                $differences[] = "{$itemPath}: attendu "
                    . json_encode($expectedValue)
                    . ', observé '
                    . json_encode($actualValue);
            }
        }

        foreach ($actual as $key => $actualValue) {
            if (!array_key_exists($key, $expected)) {
                $itemPath = $path === '' ? (string) $key : "{$path}.{$key}";
                $differences[] = "{$itemPath}: objet inattendu, observé "
                    . json_encode($actualValue);
            }
        }

        return $differences;
    }

    private function columnDefinition(
        int $position,
        string $type,
        string $nullable,
        ?string $default,
        string $extra = '',
        ?string $charset = null,
        ?string $collation = null
    ): array {
        return [
            'ordinal_position' => $position,
            'column_type' => $type,
            'is_nullable' => $nullable,
            'column_default' => $default,
            'extra' => $extra,
            'character_set_name' => $charset,
            'collation_name' => $collation
        ];
    }

    private function indexDefinition(
        array $columns,
        bool $unique
    ): array {
        $index = [];
        foreach ($columns as $position => $column) {
            $index[] = [
                'non_unique' => $unique ? 0 : 1,
                'seq_in_index' => $position + 1,
                'column_name' => $column,
                'sub_part' => null,
                'index_type' => 'BTREE'
            ];
        }

        return $index;
    }

    private function constraintDefinition(
        string $type,
        array $columns,
        ?string $referencedTable = null,
        ?string $referencedColumn = null,
        ?string $deleteRule = null,
        ?string $updateRule = null
    ): array {
        $definitions = [];
        foreach ($columns as $position => $column) {
            $definitions[] = [
                'ordinal_position' => $position + 1,
                'column_name' => $column,
                'referenced_table_name' => $referencedTable,
                'referenced_column_name' => $referencedColumn,
                'delete_rule' => $deleteRule,
                'update_rule' => $updateRule
            ];
        }

        return [
            'constraint_type' => $type,
            'columns' => $definitions
        ];
    }

    private function userTableSnapshot(
        string $status,
        bool $authVersion,
        bool $uniqueEmail
    ): array {
        $columns = [
            'id_utilisateur' => $this->columnDefinition(
                1,
                'int unsigned',
                'NO',
                null,
                'auto_increment'
            ),
            'identifiant_connexion' => $this->columnDefinition(
                2,
                'varchar(100)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'email' => $this->columnDefinition(
                3,
                'varchar(150)',
                'YES',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'mot_de_passe_hash' => $this->columnDefinition(
                4,
                'varchar(255)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'role' => $this->columnDefinition(
                5,
                "enum('CANDIDAT','AGENT_CENTRE','AGENT_ADMINISTRATIF','SECRETAIRE_ACADEMIQUE','CORRECTEUR','MEMBRE_COMMISSION','RESPONSABLE_FACULTE','ADMINISTRATEUR','DSI')",
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'statut_compte' => $this->columnDefinition(
                6,
                $status === 'initial'
                    ? "enum('ACTIF','SUSPENDU','DESACTIVE')"
                    : "enum('EN_ATTENTE_ACTIVATION','ACTIF','SUSPENDU','DESACTIVE')",
                'NO',
                $status === 'initial'
                    ? 'ACTIF'
                    : 'EN_ATTENTE_ACTIVATION',
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            )
        ];

        if ($authVersion) {
            $columns['auth_version'] = $this->columnDefinition(
                7,
                'int unsigned',
                'NO',
                '0'
            );
        }
        $columns['id_centre'] = $this->columnDefinition(
            $authVersion ? 8 : 7,
            'int unsigned',
            'YES',
            null
        );

        $indexes = [
            'PRIMARY' => $this->indexDefinition(
                ['id_utilisateur'],
                true
            ),
            'fk_utilisateurs_systeme_centre' => $this->indexDefinition(
                ['id_centre'],
                false
            ),
            'uq_utilisateurs_systeme_identifiant' => $this->indexDefinition(
                ['identifiant_connexion'],
                true
            )
        ];
        $constraints = [
            'PRIMARY' => $this->constraintDefinition(
                'PRIMARY KEY',
                ['id_utilisateur']
            ),
            'fk_utilisateurs_systeme_centre' => $this->constraintDefinition(
                'FOREIGN KEY',
                ['id_centre'],
                'centres_collecte',
                'id_centre',
                'NO ACTION',
                'NO ACTION'
            ),
            'uq_utilisateurs_systeme_identifiant' => $this->constraintDefinition(
                'UNIQUE',
                ['identifiant_connexion']
            )
        ];

        if ($uniqueEmail) {
            $indexes['uq_utilisateurs_email'] = $this->indexDefinition(
                ['email'],
                true
            );
            $constraints['uq_utilisateurs_email'] = $this->constraintDefinition(
                'UNIQUE',
                ['email']
            );
        }

        ksort($columns);
        ksort($indexes);
        ksort($constraints);

        return [
            'engine' => 'InnoDB',
            'table_collation' => 'utf8mb4_unicode_ci',
            'columns' => $columns,
            'indexes' => $indexes,
            'constraints' => $constraints
        ];
    }

    private function candidateTableSnapshot(
        bool $laterColumns,
        bool $uniqueEmail
    ): array {
        $columns = [
            'id_candidat' => $this->columnDefinition(
                1,
                'int unsigned',
                'NO',
                null,
                'auto_increment'
            ),
            'id_utilisateur' => $this->columnDefinition(
                2,
                'int unsigned',
                'NO',
                null
            ),
            'identifiant' => $this->columnDefinition(
                3,
                'varchar(50)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'nom' => $this->columnDefinition(
                4,
                'varchar(100)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'prenom' => $this->columnDefinition(
                5,
                'varchar(100)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            )
        ];

        $position = 6;
        if ($laterColumns) {
            $columns['sexe'] = $this->columnDefinition(
                $position++,
                "enum('FEMININ','MASCULIN')",
                'YES',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            );
        }

        $columns['email'] = $this->columnDefinition(
            $position++,
            'varchar(150)',
            'NO',
            null,
            '',
            'utf8mb4',
            'utf8mb4_unicode_ci'
        );
        $columns['telephone'] = $this->columnDefinition(
            $position++,
            'varchar(30)',
            'YES',
            null,
            '',
            'utf8mb4',
            'utf8mb4_unicode_ci'
        );
        $columns['date_naissance'] = $this->columnDefinition(
            $position++,
            'date',
            'NO',
            null
        );
        $columns['lieu_naissance'] = $this->columnDefinition(
            $position++,
            'varchar(150)',
            'NO',
            null,
            '',
            'utf8mb4',
            'utf8mb4_unicode_ci'
        );
        $columns['serie_bac'] = $this->columnDefinition(
            $position++,
            'varchar(10)',
            'NO',
            null,
            '',
            'utf8mb4',
            'utf8mb4_unicode_ci'
        );

        if ($laterColumns) {
            $columns['serie_bac_equivalente'] = $this->columnDefinition(
                $position++,
                'varchar(50)',
                'YES',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            );
        }

        $columns['statut_scolaire'] = $this->columnDefinition(
            $position,
            "enum('TITULAIRE_BAC','ELEVE_TERMINALE')",
            'NO',
            null,
            '',
            'utf8mb4',
            'utf8mb4_unicode_ci'
        );

        $indexes = [
            'PRIMARY' => $this->indexDefinition(['id_candidat'], true),
            'idx_candidats_email' => $this->indexDefinition(
                ['email'],
                false
            ),
            'uq_candidats_identifiant' => $this->indexDefinition(
                ['identifiant'],
                true
            ),
            'uq_candidats_utilisateur' => $this->indexDefinition(
                ['id_utilisateur'],
                true
            )
        ];
        $constraints = [
            'PRIMARY' => $this->constraintDefinition(
                'PRIMARY KEY',
                ['id_candidat']
            ),
            'fk_candidats_utilisateur' => $this->constraintDefinition(
                'FOREIGN KEY',
                ['id_utilisateur'],
                'utilisateurs_systeme',
                'id_utilisateur',
                'NO ACTION',
                'NO ACTION'
            ),
            'uq_candidats_identifiant' => $this->constraintDefinition(
                'UNIQUE',
                ['identifiant']
            ),
            'uq_candidats_utilisateur' => $this->constraintDefinition(
                'UNIQUE',
                ['id_utilisateur']
            )
        ];

        if ($uniqueEmail) {
            $indexes['uq_candidats_email'] = $this->indexDefinition(
                ['email'],
                true
            );
            $constraints['uq_candidats_email'] = $this->constraintDefinition(
                'UNIQUE',
                ['email']
            );
        }

        ksort($columns);
        ksort($indexes);
        ksort($constraints);

        return [
            'engine' => 'InnoDB',
            'table_collation' => 'utf8mb4_unicode_ci',
            'columns' => $columns,
            'indexes' => $indexes,
            'constraints' => $constraints
        ];
    }

    private function tokenTableSnapshot(
        bool $withInvalidation,
        bool $withRecovery
    ): array {
        $columns = [
            'id_jeton' => $this->columnDefinition(
                1,
                'int unsigned',
                'NO',
                null,
                'auto_increment'
            ),
            'id_utilisateur' => $this->columnDefinition(
                2,
                'int unsigned',
                'NO',
                null
            ),
            'type_jeton' => $this->columnDefinition(
                3,
                $withRecovery
                    ? "enum('ACTIVATION','REINITIALISATION_MDP','RECUPERATION_2FA')"
                    : "enum('ACTIVATION','REINITIALISATION_MDP')",
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'empreinte_jeton' => $this->columnDefinition(
                4,
                'char(64)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'date_expiration' => $this->columnDefinition(
                5,
                'datetime',
                'NO',
                null
            ),
            'date_utilisation' => $this->columnDefinition(
                6,
                'datetime',
                'YES',
                null
            )
        ];

        if ($withInvalidation) {
            $columns['date_invalidation'] = $this->columnDefinition(
                7,
                'datetime',
                'YES',
                null
            );
        }

        $columns['date_creation'] = $this->columnDefinition(
            $withInvalidation ? 8 : 7,
            'datetime',
            'NO',
            'CURRENT_TIMESTAMP',
            'DEFAULT_GENERATED'
        );
        $indexes = [
            'PRIMARY' => $this->indexDefinition(['id_jeton'], true),
            'idx_jetons_expiration' => $this->indexDefinition(
                ['date_expiration'],
                false
            ),
            'idx_jetons_utilisateur_type' => $this->indexDefinition(
                ['id_utilisateur', 'type_jeton'],
                false
            ),
            'uq_jetons_empreinte' => $this->indexDefinition(
                ['empreinte_jeton'],
                true
            )
        ];
        if ($withInvalidation) {
            $indexes['idx_jetons_invalidation'] = $this->indexDefinition(
                ['date_invalidation'],
                false
            );
        }

        $constraints = [
            'PRIMARY' => $this->constraintDefinition(
                'PRIMARY KEY',
                ['id_jeton']
            ),
            'fk_jetons_utilisateur' => $this->constraintDefinition(
                'FOREIGN KEY',
                ['id_utilisateur'],
                'utilisateurs_systeme',
                'id_utilisateur',
                'CASCADE',
                'NO ACTION'
            ),
            'uq_jetons_empreinte' => $this->constraintDefinition(
                'UNIQUE',
                ['empreinte_jeton']
            )
        ];

        ksort($columns);
        ksort($indexes);
        ksort($constraints);

        return [
            'engine' => 'InnoDB',
            'table_collation' => 'utf8mb4_unicode_ci',
            'columns' => $columns,
            'indexes' => $indexes,
            'constraints' => $constraints
        ];
    }

    private function rateLimitTableSnapshot(bool $updatedEnum): array
    {
        $actionValues = [
            'CONNEXION',
            'VERIFICATION_2FA',
            'RECUPERATION_2FA'
        ];
        if ($updatedEnum) {
            $actionValues[] = 'ACTIVATION_COMPTE';
            $actionValues[] = 'REINITIALISATION_MDP';
        }

        $columns = [
            'id_limite' => $this->columnDefinition(
                1,
                'int unsigned',
                'NO',
                null,
                'auto_increment'
            ),
            'type_action' => $this->columnDefinition(
                2,
                "enum('" . implode("','", $actionValues) . "')",
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'type_cible' => $this->columnDefinition(
                3,
                "enum('IDENTIFIANT','ADRESSE_IP','UTILISATEUR')",
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'empreinte_cible' => $this->columnDefinition(
                4,
                'char(64)',
                'NO',
                null,
                '',
                'utf8mb4',
                'utf8mb4_unicode_ci'
            ),
            'nombre_echecs' => $this->columnDefinition(
                5,
                'smallint unsigned',
                'NO',
                '0'
            ),
            'debut_fenetre' => $this->columnDefinition(
                6,
                'datetime',
                'NO',
                null
            ),
            'derniere_tentative' => $this->columnDefinition(
                7,
                'datetime',
                'NO',
                null
            ),
            'bloque_jusqua' => $this->columnDefinition(
                8,
                'datetime',
                'YES',
                null
            ),
            'date_creation' => $this->columnDefinition(
                9,
                'datetime',
                'NO',
                'CURRENT_TIMESTAMP',
                'DEFAULT_GENERATED'
            ),
            'date_modification' => $this->columnDefinition(
                10,
                'datetime',
                'NO',
                'CURRENT_TIMESTAMP',
                'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'
            )
        ];

        return [
            'engine' => 'InnoDB',
            'table_collation' => 'utf8mb4_unicode_ci',
            'columns' => $columns,
            'indexes' => [
                'PRIMARY' => $this->indexDefinition(
                    ['id_limite'],
                    true
                ),
                'idx_limites_blocage' => $this->indexDefinition(
                    ['bloque_jusqua'],
                    false
                ),
                'idx_limites_derniere_tentative' => $this->indexDefinition(
                    ['derniere_tentative'],
                    false
                ),
                'uq_limites_action_cible' => $this->indexDefinition(
                    ['type_action', 'type_cible', 'empreinte_cible'],
                    true
                )
            ],
            'constraints' => [
                'PRIMARY' => $this->constraintDefinition(
                    'PRIMARY KEY',
                    ['id_limite']
                ),
                'uq_limites_action_cible' => $this->constraintDefinition(
                    'UNIQUE',
                    [
                        'type_action',
                        'type_cible',
                        'empreinte_cible'
                    ]
                )
            ]
        ];
    }

    private function requireOneSnapshot(
        string $migrationId,
        string $table,
        array $expectedStates,
        ?array $actual = null
    ): ?string {
        $actual ??= $this->schemaSnapshot($table);
        if ($actual === null) {
            return null;
        }

        $differencesByState = [];
        foreach ($expectedStates as $state => $expected) {
            $differences = $this->schemaDifferences($expected, $actual);
            if ($differences === []) {
                return (string) $state;
            }
            $differencesByState[$state] = $differences;
        }

        uasort(
            $differencesByState,
            static fn(array $left, array $right): int => count($left) <=> count($right)
        );
        $closestState = array_key_first($differencesByState);
        $differences = $differencesByState[$closestState];
        throw new RuntimeException(
            "Baseline {$migrationId} refusée : {$table} ne correspond à aucun état autorisé. "
            . "Écart le plus proche ({$closestState}) : "
            . implode('; ', $differences)
        );
    }

    /**
     * Recognize untracked legacy migrations without rerunning their DDL.
     */
    private function wasLegacyMigrationApplied(string $migrationId): bool
    {
        if ($migrationId === '003_creation_table_limites_authentification.sql') {
            $table = 'limites_tentatives_authentification';
            if (!$this->tableExists($table)) {
                return false;
            }

            $engineStatement = $this->connection->prepare(
                'SELECT
                    engine AS engine,
                    table_collation AS table_collation
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = :table'
            );
            $engineStatement->execute(['table' => $table]);
            $tableInfo = $engineStatement->fetch(PDO::FETCH_ASSOC);

            $expectedColumns = [
                'id_limite' => [
                    'type' => 'int unsigned',
                    'nullable' => 'NO',
                    'default' => null,
                    'extra' => 'auto_increment'
                ],
                'type_action' => [
                    'type' => 'enum',
                    'nullable' => 'NO',
                    'default' => null,
                    'extra' => '',
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci'
                ],
                'type_cible' => [
                    'type' => 'enum',
                    'nullable' => 'NO',
                    'default' => null,
                    'extra' => '',
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci'
                ],
                'empreinte_cible' => [
                    'type' => 'char(64)',
                    'nullable' => 'NO',
                    'default' => null,
                    'extra' => '',
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci'
                ],
                'nombre_echecs' => [
                    'type' => 'smallint unsigned',
                    'nullable' => 'NO',
                    'default' => '0',
                    'extra' => ''
                ],
                'debut_fenetre' => [
                    'type' => 'datetime',
                    'nullable' => 'NO',
                    'default' => null,
                    'extra' => ''
                ],
                'derniere_tentative' => [
                    'type' => 'datetime',
                    'nullable' => 'NO',
                    'default' => null,
                    'extra' => ''
                ],
                'bloque_jusqua' => [
                    'type' => 'datetime',
                    'nullable' => 'YES',
                    'default' => null,
                    'extra' => ''
                ],
                'date_creation' => [
                    'type' => 'datetime',
                    'nullable' => 'NO',
                    'default' => 'CURRENT_TIMESTAMP',
                    'extra' => 'DEFAULT_GENERATED'
                ],
                'date_modification' => [
                    'type' => 'datetime',
                    'nullable' => 'NO',
                    'default' => 'CURRENT_TIMESTAMP',
                    'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'
                ]
            ];

            $columnsStatement = $this->connection->prepare(
                'SELECT column_name
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = :table
                 ORDER BY ordinal_position'
            );
            $columnsStatement->execute(['table' => $table]);
            $actualColumnNames = $columnsStatement->fetchAll(PDO::FETCH_COLUMN);

            if ($actualColumnNames !== array_keys($expectedColumns)) {
                throw new RuntimeException(
                    'La migration 003 semble partiellement appliquée ; vérification manuelle requise.'
                );
            }

            foreach ($expectedColumns as $column => $expected) {
                $info = $this->columnInfo($table, $column);
                if (
                    $info === null
                    || (
                        $expected['type'] !== 'enum'
                        && $info['column_type'] !== $expected['type']
                    )
                    || $info['is_nullable'] !== $expected['nullable']
                    || $info['column_default'] !== $expected['default']
                    || $info['extra'] !== $expected['extra']
                    || (
                        isset($expected['charset'])
                        && $info['character_set_name'] !== $expected['charset']
                    )
                    || (
                        isset($expected['collation'])
                        && $info['collation_name'] !== $expected['collation']
                    )
                ) {
                    throw new RuntimeException(
                        'La migration 003 semble partiellement appliquée ; vérification manuelle requise.'
                    );
                }
            }

            $typeAction = $this->columnInfo($table, 'type_action');
            $typeCible = $this->columnInfo($table, 'type_cible');
            $actionValues = $typeAction === null
                ? []
                : $this->enumValues($typeAction['column_type']);
            $targetValues = $typeCible === null
                ? []
                : $this->enumValues($typeCible['column_type']);
            $initialActionValues = [
                'CONNEXION',
                'VERIFICATION_2FA',
                'RECUPERATION_2FA'
            ];
            $updatedActionValues = [
                ...$initialActionValues,
                'ACTIVATION_COMPTE',
                'REINITIALISATION_MDP'
            ];
            $expectedTargetValues = [
                'IDENTIFIANT',
                'ADRESSE_IP',
                'UTILISATEUR'
            ];
            $idColumn = $this->columnInfo($table, 'id_limite');
            $indexNamesStatement = $this->connection->prepare(
                'SELECT DISTINCT index_name
                 FROM information_schema.statistics
                 WHERE table_schema = DATABASE()
                   AND table_name = :table
                 ORDER BY index_name'
            );
            $indexNamesStatement->execute(['table' => $table]);
            $actualIndexNames = $indexNamesStatement->fetchAll(PDO::FETCH_COLUMN);
            $constraintStatement = $this->connection->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.table_constraints
                 WHERE constraint_schema = DATABASE()
                   AND table_name = :table
                   AND constraint_type IN ('FOREIGN KEY', 'CHECK')"
            );
            $constraintStatement->execute(['table' => $table]);
            $unexpectedConstraintCount = (int) $constraintStatement
                ->fetchColumn();
            $expectedIndexNames = [
                'PRIMARY',
                'idx_limites_blocage',
                'idx_limites_derniere_tentative',
                'uq_limites_action_cible'
            ];
            sort($actualIndexNames, SORT_STRING | SORT_FLAG_CASE);
            sort($expectedIndexNames, SORT_STRING | SORT_FLAG_CASE);

            if (
                !in_array($actionValues, [
                    $initialActionValues,
                    $updatedActionValues
                ], true)
                || $targetValues !== $expectedTargetValues
                || $tableInfo === false
                || $tableInfo['engine'] !== 'InnoDB'
                || $tableInfo['table_collation'] !== 'utf8mb4_unicode_ci'
                || $idColumn === null
                || $actualIndexNames !== $expectedIndexNames
                || $unexpectedConstraintCount !== 0
                || !$this->indexMatches(
                    $table,
                    'PRIMARY',
                    ['id_limite'],
                    true
                )
                || !$this->indexMatches(
                    $table,
                    'uq_limites_action_cible',
                    ['type_action', 'type_cible', 'empreinte_cible'],
                    true
                )
                || !$this->indexMatches(
                    $table,
                    'idx_limites_blocage',
                    ['bloque_jusqua'],
                    false
                )
                || !$this->indexMatches(
                    $table,
                    'idx_limites_derniere_tentative',
                    ['derniere_tentative'],
                    false
                )
            ) {
                throw new RuntimeException(
                    'La migration 003 semble partiellement appliquée ; vérification manuelle requise.'
                );
            }

            return true;
        }

        if ($migrationId === '003a_utilisateurs_systeme_email.sql') {
            $tableOptions = $this->tableOptions('utilisateurs_systeme');
            if ($tableOptions === null) {
                return false;
            }
            $email = $this->columnInfo('utilisateurs_systeme', 'email');
            if ($email === null) {
                return false;
            }

            $this->requireOneSnapshot(
                $migrationId,
                'utilisateurs_systeme',
                [
                    'après 003a' => $this->userTableSnapshot(
                        'initial',
                        false,
                        false
                    ),
                    'après 004' => $this->userTableSnapshot(
                        'updated',
                        false,
                        false
                    ),
                    'après 006' => $this->userTableSnapshot(
                        'updated',
                        false,
                        true
                    ),
                    'après 008' => $this->userTableSnapshot(
                        'updated',
                        true,
                        true
                    )
                ]
            );

            return true;
        }

        if ($migrationId === '004_gestion_jetons_compte.sql') {
            if ($this->tableOptions('utilisateurs_systeme') === null) {
                return false;
            }

            $status = $this->columnInfo(
                'utilisateurs_systeme',
                'statut_compte'
            );
            if ($status === null) {
                throw new RuntimeException(
                    'Baseline 004 refusée : utilisateurs_systeme.statut_compte est absente.'
                );
            }

            $initialStatus = [
                'data_type' => 'enum',
                'column_type' => "enum('ACTIF','SUSPENDU','DESACTIVE')",
                'is_nullable' => 'NO',
                'column_default' => 'ACTIF',
                'extra' => '',
                'character_set_name' => 'utf8mb4',
                'collation_name' => 'utf8mb4_unicode_ci'
            ];
            $updatedStatus = [
                ...$initialStatus,
                'column_type' => "enum('EN_ATTENTE_ACTIVATION','ACTIF','SUSPENDU','DESACTIVE')",
                'column_default' => 'EN_ATTENTE_ACTIVATION'
            ];
            $actualStatus = [
                'data_type' => $status['data_type'],
                'column_type' => $status['column_type'],
                'is_nullable' => $status['is_nullable'],
                'column_default' => $status['column_default'],
                'extra' => $status['extra'],
                'character_set_name' => $status['character_set_name'],
                'collation_name' => $status['collation_name']
            ];
            $statusState = null;
            foreach ([
                'before' => $initialStatus,
                'after' => $updatedStatus
            ] as $state => $expected) {
                if ($this->schemaDifferences($expected, $actualStatus) === []) {
                    $statusState = $state;
                    break;
                }
            }
            if ($statusState === null) {
                throw new RuntimeException(
                    'Baseline 004 refusée : utilisateurs_systeme.statut_compte : '
                    . implode(
                        '; ',
                        $this->schemaDifferences(
                            $updatedStatus,
                            $actualStatus
                        )
                    )
                );
            }

            $userStates = $statusState === 'before'
                ? [
                    'avant 004' => $this->userTableSnapshot(
                        'initial',
                        false,
                        false
                    )
                ]
                : [
                    'après 004' => $this->userTableSnapshot(
                        'updated',
                        false,
                        false
                    ),
                    'après 006' => $this->userTableSnapshot(
                        'updated',
                        false,
                        true
                    ),
                    'après 008' => $this->userTableSnapshot(
                        'updated',
                        true,
                        true
                    )
                ];
            $this->requireOneSnapshot(
                $migrationId,
                'utilisateurs_systeme',
                $userStates
            );

            $tokenTable = $this->schemaSnapshot('jetons_compte');
            if ($tokenTable === null) {
                if ($statusState === 'before') {
                    return false;
                }

                throw new RuntimeException(
                    'Baseline 004 refusée : le statut d’activation est modifié mais jetons_compte est absente.'
                );
            }

            if ($statusState === 'before') {
                throw new RuntimeException(
                    'Baseline 004 refusée : jetons_compte existe alors que statut_compte conserve sa définition initiale.'
                );
            }

            $this->requireOneSnapshot(
                $migrationId,
                'jetons_compte',
                [
                    'après 004' => $this->tokenTableSnapshot(false, false),
                    'après 005' => $this->tokenTableSnapshot(true, false),
                    'après 012' => $this->tokenTableSnapshot(true, true)
                ],
                $tokenTable
            );

            return true;
        }

        if ($migrationId === '005_amelioration_jetons_compte.sql') {
            $actual = $this->schemaSnapshot('jetons_compte');
            if ($actual === null) {
                return false;
            }

            $state = $this->requireOneSnapshot(
                $migrationId,
                'jetons_compte',
                [
                    'après 004' => $this->tokenTableSnapshot(false, false),
                    'après 005' => $this->tokenTableSnapshot(true, false),
                    'après 012' => $this->tokenTableSnapshot(true, true)
                ],
                $actual
            );
            return $state !== 'après 004';
        }

        if ($migrationId === '006_unicite_emails.sql') {
            $users = $this->schemaSnapshot('utilisateurs_systeme');
            if ($users === null) {
                return false;
            }

            $candidates = $this->schemaSnapshot('candidats');
            if ($candidates === null) {
                throw new RuntimeException(
                    'Baseline 006 refusée : table candidats absente.'
                );
            }

            $userIndexExists = array_key_exists(
                'uq_utilisateurs_email',
                $users['indexes']
            );
            $candidateIndexExists = array_key_exists(
                'uq_candidats_email',
                $candidates['indexes']
            );
            if (!$userIndexExists && !$candidateIndexExists) {
                return false;
            }
            if ($userIndexExists !== $candidateIndexExists) {
                $missingIndex = $userIndexExists
                    ? 'uq_candidats_email'
                    : 'uq_utilisateurs_email';
                $presentIndex = $userIndexExists
                    ? 'uq_utilisateurs_email'
                    : 'uq_candidats_email';
                throw new RuntimeException(
                    "Baseline 006 refusée : index {$missingIndex} absent, "
                    . "alors que {$presentIndex} est présent."
                );
            }

            $this->requireOneSnapshot(
                $migrationId,
                'utilisateurs_systeme',
                [
                    'après 006' => $this->userTableSnapshot(
                        'updated',
                        false,
                        true
                    ),
                    'après 008' => $this->userTableSnapshot(
                        'updated',
                        true,
                        true
                    )
                ],
                $users
            );

            $this->requireOneSnapshot(
                $migrationId,
                'candidats',
                [
                    'avant 009' => $this->candidateTableSnapshot(
                        false,
                        true
                    ),
                    'après 009' => $this->candidateTableSnapshot(
                        true,
                        true
                    )
                ],
                $candidates
            );

            return true;
        }

        if ($migrationId === '007_limitation_activation_reinitialisation.sql') {
            $actual = $this->schemaSnapshot(
                'limites_tentatives_authentification'
            );
            if ($actual === null) {
                return false;
            }

            $state = $this->requireOneSnapshot(
                $migrationId,
                'limites_tentatives_authentification',
                [
                    'après 003' => $this->rateLimitTableSnapshot(false),
                    'après 007' => $this->rateLimitTableSnapshot(true)
                ],
                $actual
            );
            if ($state === 'après 003') {
                return false;
            }

            return true;
        }

        return false;
    }

    private function getAppliedMigrations(): array
    {
        if (!$this->historyTableExists()) {
            return [];
        }

        $rows = $this->connection
            ->query(
                'SELECT migration, checksum
                 FROM schema_migrations'
            )
            ->fetchAll(PDO::FETCH_ASSOC);

        $applied = [];
        foreach ($rows as $row) {
            $applied[$row['migration']] = $row['checksum'];
        }

        return $applied;
    }

    private function verifySchema(
        array $expectedTables,
        array $expectedTriggers = [],
        array $expectedColumns = []
    ): void {
        $actualTables = $this->connection
            ->query('SHOW TABLES')
            ->fetchAll(PDO::FETCH_COLUMN);

        foreach ($expectedTables as $table) {
            if (!in_array($table, $actualTables, true)) {
                throw new RuntimeException(
                    "Table manquante : {$table}. Baseline annulée."
                );
            }
        }

        foreach ($expectedColumns as $table => $columns) {
            foreach ($columns as $column) {
                if ($this->columnInfo($table, $column) === null) {
                    throw new RuntimeException(
                        "Colonne manquante : {$table}.{$column}. Baseline annulée."
                    );
                }
            }
        }

        if ($expectedTriggers !== []) {
            $actualTriggers = $this->connection
                ->query('SHOW TRIGGERS')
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

    public function registerBaseline(
        string $migrationFilename,
        array $expectedTables,
        array $expectedTriggers = [],
        array $expectedColumns = []
    ): void {
        $migration = null;
        foreach ($this->migrationFiles as $candidate) {
            if ($candidate['id'] === $migrationFilename) {
                $migration = $candidate;
                break;
            }
        }

        if ($migration === null) {
            throw new RuntimeException(
                "Migration de baseline inconnue : {$migrationFilename}"
            );
        }

        $this->verifySchema(
            $expectedTables,
            $expectedTriggers,
            $expectedColumns
        );

        $this->createHistoryTable();
        $checksum = hash_file('sha256', $migration['path']);

        if (!is_string($checksum)) {
            throw new RuntimeException(
                "Impossible de calculer la somme de contrôle de {$migrationFilename}."
            );
        }

        $statement = $this->connection->prepare(
            'SELECT checksum
             FROM schema_migrations
             WHERE migration = :migration'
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

        $this->recordMigration($migrationFilename, $checksum);
        echo "{$migrationFilename} : baseline enregistrée." . PHP_EOL;
    }

    private function recordMigration(
        string $migrationId,
        string $checksum
    ): void {
        $statement = $this->connection->prepare(
            'INSERT INTO schema_migrations (migration, checksum)
             VALUES (:migration, :checksum)'
        );
        $statement->execute([
            'migration' => $migrationId,
            'checksum' => $checksum
        ]);
    }

    private function normalizeLegacyStatement(
        string $statement,
        string $migrationId
    ): ?string {
        if (
            preg_match(
                '/\AUSE\s+`?([a-zA-Z0-9_]+)`?\z/i',
                trim($statement),
                $matches
            ) === 1
        ) {
            if ($matches[1] !== $this->legacySchemaName) {
                throw new RuntimeException(
                    "La migration {$migrationId} tente de sélectionner une base non autorisée."
                );
            }

            return null;
        }

        if ($migrationId === '018_cloture_anonymat_p6.sql') {
            $legacySchema = $this->connection->quote(
                $this->legacySchemaName
            );
            $currentSchema = $this->connection->quote(
                $this->connectionSchemaName
            );
            $statement = str_replace(
                "TABLE_SCHEMA = {$legacySchema}",
                "TABLE_SCHEMA = {$currentSchema}",
                $statement
            );
        }

        if (preg_match('/\b(?:app_metier|app_evaluation)\s*\./i', $statement)) {
            throw new RuntimeException(
                "La migration {$migrationId} contient une référence explicite à un autre schéma."
            );
        }

        return $statement;
    }

    public function status(): void
    {
        $applied = $this->getAppliedMigrations();

        if (!$this->historyTableExists()) {
            echo "[HISTORIQUE ABSENT] Aucune table schema_migrations." . PHP_EOL;
        }

        foreach ($this->migrationFiles as $migration) {
            $migrationId = $migration['id'];
            $checksum = hash_file('sha256', $migration['path']);

            if (!is_string($checksum)) {
                throw new RuntimeException(
                    "Impossible de calculer la somme de contrôle de {$migrationId}."
                );
            }

            if (array_key_exists($migrationId, $applied)) {
                echo $checksum === $applied[$migrationId]
                    ? "[APPLIQUÉE] {$migrationId}"
                    : "[MODIFIÉE] {$migrationId}";
                echo PHP_EOL;
                continue;
            }

            if ($this->wasLegacyMigrationApplied($migrationId)) {
                echo "[APPLIQUÉE NON ENREGISTRÉE] {$migrationId}" . PHP_EOL;
                continue;
            }

            echo "[EN ATTENTE] {$migrationId}" . PHP_EOL;
        }
    }

    public function migrate(): void
    {
        $this->createHistoryTable();
        $applied = $this->getAppliedMigrations();

        foreach ($this->migrationFiles as $migration) {
            $migrationId = $migration['id'];
            $path = $migration['path'];
            $checksum = hash_file('sha256', $path);

            if (!is_string($checksum)) {
                throw new RuntimeException(
                    "Impossible de calculer la somme de contrôle de {$migrationId}."
                );
            }

            if (array_key_exists($migrationId, $applied)) {
                if ($applied[$migrationId] !== $checksum) {
                    throw new RuntimeException(
                        "Le contenu de la migration {$migrationId} a changé."
                    );
                }

                echo "[IGNORÉE] {$migrationId} : déjà appliquée." . PHP_EOL;
                continue;
            }

            if ($this->wasLegacyMigrationApplied($migrationId)) {
                $this->recordMigration($migrationId, $checksum);
                $applied[$migrationId] = $checksum;
                echo "[BASELINE] {$migrationId} : effets déjà présents." . PHP_EOL;
                continue;
            }

            $sql = file_get_contents($path);
            if ($sql === false) {
                throw new RuntimeException(
                    "Impossible de lire la migration {$migrationId}."
                );
            }

            $statements = SqlStatementParser::split($sql);

            try {
                foreach ($statements as $statement) {
                    $normalized = $this->normalizeLegacyStatement(
                        $statement,
                        $migrationId
                    );

                    if ($normalized !== null && trim($normalized) !== '') {
                        $this->connection->exec($normalized);
                    }
                }

                $this->recordMigration($migrationId, $checksum);
                $applied[$migrationId] = $checksum;

                echo "[APPLIQUÉE] {$migrationId}" . PHP_EOL;
            } catch (Throwable $exception) {
                throw new RuntimeException(
                    "Échec de la migration {$migrationId} : "
                    . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }
}
