<?php

use FstUcc\Backend\Database\MigrationRunner;

require dirname(__DIR__) . '/vendor/autoload.php';

final class SnapshotPDOStatement extends PDOStatement
{
    private Closure $resolver;
    private array $rows = [];
    private int $position = 0;

    public function __construct(Closure $resolver)
    {
        $this->resolver = $resolver;
    }

    public function execute(?array $params = null): bool
    {
        $this->rows = ($this->resolver)($params ?? []);
        $this->position = 0;

        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if (!isset($this->rows[$this->position])) {
            return false;
        }

        return $this->formatRow(
            $this->rows[$this->position++],
            $mode
        );
    }

    public function fetchAll(
        int $mode = PDO::FETCH_DEFAULT,
        mixed ...$args
    ): array {
        $rows = array_slice($this->rows, $this->position);
        $this->position = count($this->rows);

        return array_map(
            fn(array $row): array => $this->formatRow($row, $mode),
            $rows
        );
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (!isset($this->rows[$this->position])) {
            return false;
        }

        $row = $this->rows[$this->position++];
        return array_values($row)[$column] ?? false;
    }

    private function formatRow(array $row, int $mode): array
    {
        if ($mode === PDO::FETCH_NUM) {
            return array_values($row);
        }
        if ($mode === PDO::FETCH_COLUMN) {
            return array_values($row);
        }

        return $row;
    }
}

final class SnapshotPDO extends PDO
{
    public array $insertedMigrations = [];
    public array $executedSql = [];

    public function __construct(
        private array $schemas,
        private array $appliedMigrations = []
    ) {
    }

    public function query(
        string $query,
        ?int $fetchMode = null,
        mixed ...$fetchModeArgs
    ): PDOStatement|false {
        $statement = $this->newStatement($query);
        $statement->execute();

        return $statement;
    }

    public function prepare(
        string $query,
        array $options = []
    ): PDOStatement|false {
        return $this->newStatement($query);
    }

    public function exec(string $statement): int|false
    {
        $this->executedSql[] = $statement;
        return 0;
    }

    private function newStatement(string $query): SnapshotPDOStatement
    {
        return new SnapshotPDOStatement(
            fn(array $params): array => $this->resolve($query, $params)
        );
    }

    private function resolve(string $query, array $params): array
    {
        $normalized = strtolower(preg_replace('/\s+/', ' ', trim($query)));

        if (str_contains($normalized, 'select database()')) {
            return [['database()' => 'app_metier']];
        }

        if (str_starts_with($normalized, 'insert into schema_migrations')) {
            $this->insertedMigrations[] = $params['migration'];
            $this->appliedMigrations[] = [
                'migration' => $params['migration'],
                'checksum' => $params['checksum']
            ];
            return [];
        }

        if (str_contains($normalized, 'from schema_migrations')) {
            if (str_contains($normalized, 'select migration, checksum')) {
                return $this->appliedMigrations;
            }
        }

        if (
            str_contains($normalized, 'information_schema.tables')
            && str_contains($normalized, 'count(*)')
        ) {
            $table = $params['table'] ?? 'schema_migrations';
            return [['count' => (int) (
                $table === 'schema_migrations'
                || isset($this->schemas[$table])
            )]];
        }

        if (
            str_contains($normalized, 'information_schema.tables')
            && str_contains($normalized, 'table_collation')
        ) {
            $table = $this->schemas[$params['table'] ?? ''] ?? null;
            return $table === null
                ? []
                : [[
                    'engine' => $table['engine'],
                    'table_collation' => $table['table_collation']
                ]];
        }

        if (str_contains($normalized, 'information_schema.columns')) {
            $table = $this->schemas[$params['table'] ?? ''] ?? null;
            if ($table === null) {
                return [];
            }

            if (isset($params['column'])) {
                $column = $table['columns'][$params['column']] ?? null;
                return $column === null
                    ? []
                    : [$this->columnRow($params['column'], $column)];
            }

            $rows = [];
            foreach ($table['columns'] as $name => $column) {
                $rows[] = $this->columnRow($name, $column);
            }
            usort(
                $rows,
                static fn(array $left, array $right): int =>
                    $left['ordinal_position'] <=> $right['ordinal_position']
            );
            return $rows;
        }

        if (str_contains($normalized, 'information_schema.statistics')) {
            $table = $this->schemas[$params['table'] ?? ''] ?? null;
            if ($table === null) {
                return [];
            }

            $rows = [];
            foreach ($table['indexes'] as $name => $index) {
                foreach ($index as $part) {
                    $rows[] = [
                        'index_name' => $name,
                        ...$part
                    ];
                }
            }
            usort(
                $rows,
                static fn(array $left, array $right): int =>
                    [$left['index_name'], $left['seq_in_index']]
                    <=> [$right['index_name'], $right['seq_in_index']]
            );
            return $rows;
        }

        if (str_contains($normalized, 'information_schema.table_constraints')) {
            $table = $this->schemas[$params['table'] ?? ''] ?? null;
            if ($table === null) {
                return [];
            }

            $rows = [];
            foreach ($table['constraints'] as $name => $constraint) {
                if ($constraint['columns'] === []) {
                    $rows[] = [
                        'constraint_name' => $name,
                        'constraint_type' => $constraint['constraint_type'],
                        'ordinal_position' => null,
                        'column_name' => null,
                        'referenced_table_name' => null,
                        'referenced_column_name' => null,
                        'delete_rule' => null,
                        'update_rule' => null
                    ];
                    continue;
                }

                foreach ($constraint['columns'] as $column) {
                    $rows[] = [
                        'constraint_name' => $name,
                        'constraint_type' => $constraint['constraint_type'],
                        ...$column
                    ];
                }
            }
            usort(
                $rows,
                static fn(array $left, array $right): int =>
                    [$left['constraint_name'], $left['ordinal_position'] ?? 0]
                    <=> [$right['constraint_name'], $right['ordinal_position'] ?? 0]
            );
            return $rows;
        }

        throw new RuntimeException("Requête de test non prise en charge : {$query}");
    }

    private function columnRow(string $name, array $column): array
    {
        preg_match('/\A([a-z]+)/i', $column['column_type'], $typeMatch);
        preg_match('/\A[a-z]+\((\d+)\)/i', $column['column_type'], $lengthMatch);

        return [
            'column_name' => $name,
            'ordinal_position' => $column['ordinal_position'],
            'data_type' => strtolower($typeMatch[1] ?? ''),
            'character_maximum_length' => isset($lengthMatch[1])
                ? (int) $lengthMatch[1]
                : null,
            'column_type' => $column['column_type'],
            'is_nullable' => $column['is_nullable'],
            'column_default' => $column['column_default'],
            'extra' => $column['extra'],
            'character_set_name' => $column['character_set_name'],
            'collation_name' => $column['collation_name']
        ];
    }
}

function assertTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function privateSnapshot(
    MigrationRunner $runner,
    string $method,
    array $arguments
): array {
    $reflection = new ReflectionMethod(MigrationRunner::class, $method);
    return $reflection->invokeArgs($runner, $arguments);
}

function migrationRunner(
    SnapshotPDO $pdo,
    string $migration
): MigrationRunner {
    $root = dirname(__DIR__, 2);
    return new MigrationRunner(
        $pdo,
        $root . DIRECTORY_SEPARATOR . 'database'
            . DIRECTORY_SEPARATOR . 'migrations',
        [$migration],
        'app_metier'
    );
}

function snapshotSchema(array $snapshot): array
{
    return [
        'engine' => $snapshot['engine'],
        'table_collation' => $snapshot['table_collation'],
        'columns' => $snapshot['columns'],
        'indexes' => $snapshot['indexes'],
        'constraints' => $snapshot['constraints']
    ];
}

function fixtureFor(string $migration): array
{
    $pdo = new SnapshotPDO([]);
    $runner = migrationRunner($pdo, $migration);

    return match ($migration) {
        'metier/003a_utilisateurs_systeme_email.sql' => [
            'utilisateurs_systeme' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'userTableSnapshot',
                    ['updated', true, true]
                )
            )
        ],
        '004_gestion_jetons_compte.sql' => [
            'utilisateurs_systeme' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'userTableSnapshot',
                    ['updated', true, true]
                )
            ),
            'jetons_compte' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'tokenTableSnapshot',
                    [true, true]
                )
            )
        ],
        '005_amelioration_jetons_compte.sql' => [
            'jetons_compte' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'tokenTableSnapshot',
                    [true, true]
                )
            )
        ],
        '006_unicite_emails.sql' => [
            'utilisateurs_systeme' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'userTableSnapshot',
                    ['updated', true, true]
                )
            ),
            'candidats' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'candidateTableSnapshot',
                    [true, true]
                )
            )
        ],
        '007_limitation_activation_reinitialisation.sql' => [
            'limites_tentatives_authentification' => snapshotSchema(
                privateSnapshot(
                    $runner,
                    'rateLimitTableSnapshot',
                    [true]
                )
            )
        ],
        default => throw new RuntimeException(
            "Migration de test inconnue : {$migration}"
        )
    };
}

function runMigrationCheck(
    string $migration,
    array $schemas,
    array $applied = []
): array {
    $pdo = new SnapshotPDO($schemas, $applied);
    $runner = migrationRunner($pdo, $migration);
    ob_start();
    try {
        $runner->migrate();
        $error = null;
    } catch (Throwable $exception) {
        $error = $exception;
    } finally {
        ob_end_clean();
    }

    return [$pdo, $error];
}

$tests = [];
$migrationPaths = [
    '003a' => 'metier/003a_utilisateurs_systeme_email.sql',
    '004' => '004_gestion_jetons_compte.sql',
    '005' => '005_amelioration_jetons_compte.sql',
    '006' => '006_unicite_emails.sql',
    '007' => '007_limitation_activation_reinitialisation.sql'
];

foreach ($migrationPaths as $name => $path) {
    $tests["structure conforme reconnue pour {$name}"] = static function () use ($name, $path): void {
        [$pdo, $error] = runMigrationCheck($path, fixtureFor($path));
        assertTest($error === null, $error?->getMessage() ?? 'Erreur inattendue.');
        assertTest(
            $pdo->insertedMigrations === [basename($path)],
            "Baseline {$name} non enregistrée."
        );
    };
}

$tests['longueur de colonne incorrecte rejetée'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['003a']);
    $schema['utilisateurs_systeme']['columns']['email']['column_type'] = 'varchar(151)';
    [$pdo, $error] = runMigrationCheck($migrationPaths['003a'], $schema);
    assertTest($error instanceof RuntimeException, 'La longueur incorrecte a été acceptée.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré la longueur incorrecte.');
};

$tests['nullabilité incorrecte rejetée'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['003a']);
    $schema['utilisateurs_systeme']['columns']['email']['is_nullable'] = 'NO';
    [$pdo, $error] = runMigrationCheck($migrationPaths['003a'], $schema);
    assertTest($error instanceof RuntimeException, 'La nullabilité incorrecte a été acceptée.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré la nullabilité incorrecte.');
};

$tests['valeur par défaut incorrecte rejetée'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['003a']);
    $schema['utilisateurs_systeme']['columns']['email']['column_default'] = 'invalide';
    [$pdo, $error] = runMigrationCheck($migrationPaths['003a'], $schema);
    assertTest($error instanceof RuntimeException, 'La valeur par défaut incorrecte a été acceptée.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré le défaut incorrect.');
};

$tests['ENUM différent rejeté'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['007']);
    $schema['limites_tentatives_authentification']['columns']['type_action']['column_type']
        = "enum('CONNEXION','VERIFICATION_2FA')";
    [$pdo, $error] = runMigrationCheck($migrationPaths['007'], $schema);
    assertTest($error instanceof RuntimeException, 'L’ENUM incomplet a été accepté.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré l’ENUM incorrect.');
};

$tests['index avec colonnes ou ordre incorrect rejeté'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['006']);
    $schema['candidats']['indexes']['uq_candidats_email']
        = $schema['candidats']['indexes']['uq_candidats_identifiant'];
    [$pdo, $error] = runMigrationCheck($migrationPaths['006'], $schema);
    assertTest($error instanceof RuntimeException, 'L’index mal défini a été accepté.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré l’index incorrect.');
};

$tests['ordre des colonnes d’index incorrect rejeté'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['004']);
    $schema['jetons_compte']['indexes']['idx_jetons_utilisateur_type'][0]['column_name']
        = 'type_jeton';
    $schema['jetons_compte']['indexes']['idx_jetons_utilisateur_type'][1]['column_name']
        = 'id_utilisateur';
    [$pdo, $error] = runMigrationCheck($migrationPaths['004'], $schema);
    assertTest($error instanceof RuntimeException, 'L’ordre incorrect a été accepté.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré l’ordre incorrect.');
};

$tests['colonne utilisateur candidat incompatible rejetée'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['006']);
    $schema['candidats']['columns']['id_utilisateur']['is_nullable'] = 'YES';
    [$pdo, $error] = runMigrationCheck($migrationPaths['006'], $schema);
    assertTest($error instanceof RuntimeException, 'La colonne incompatible a été acceptée.');
    assertTest(
        str_contains($error->getMessage(), 'columns.id_utilisateur.is_nullable'),
        'Le message ne précise pas la différence de nullabilité.'
    );
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré la colonne incompatible.');
};

$tests['clé étrangère incorrecte rejetée'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['004']);
    $schema['jetons_compte']['constraints']['fk_jetons_utilisateur']['columns'][0]
        ['referenced_table_name'] = 'autre_table';
    [$pdo, $error] = runMigrationCheck($migrationPaths['004'], $schema);
    assertTest($error instanceof RuntimeException, 'La clé étrangère incorrecte a été acceptée.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré la FK incorrecte.');
};

$tests['contrainte inattendue rejetée'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['004']);
    $schema['jetons_compte']['constraints']['chk_inattendue'] = [
        'constraint_type' => 'CHECK',
        'columns' => []
    ];
    [$pdo, $error] = runMigrationCheck($migrationPaths['004'], $schema);
    assertTest($error instanceof RuntimeException, 'La contrainte inattendue a été acceptée.');
    assertTest($pdo->insertedMigrations === [], 'Une baseline a été inscrite malgré la contrainte inattendue.');
};

$tests['structure partielle ne crée aucune baseline'] = static function () use ($migrationPaths): void {
    $schema = fixtureFor($migrationPaths['004']);
    unset($schema['jetons_compte']['indexes']['uq_jetons_empreinte']);
    unset($schema['jetons_compte']['constraints']['uq_jetons_empreinte']);
    [$pdo, $error] = runMigrationCheck($migrationPaths['004'], $schema);
    assertTest($error instanceof RuntimeException, 'La structure partielle a été acceptée.');
    assertTest($pdo->insertedMigrations === [], 'La structure partielle a créé une baseline.');
};

$tests['migration déjà inscrite ignorée'] = static function () use ($migrationPaths): void {
    $path = $migrationPaths['003a'];
    $root = dirname(__DIR__, 2);
    $checksum = hash_file(
        'sha256',
        $root . DIRECTORY_SEPARATOR . 'database'
            . DIRECTORY_SEPARATOR . 'migrations'
            . DIRECTORY_SEPARATOR . str_replace(
                '/',
                DIRECTORY_SEPARATOR,
                $path
            )
    );
    $applied = [[
        'migration' => basename($path),
        'checksum' => $checksum
    ]];
    [$pdo, $error] = runMigrationCheck($path, [], $applied);
    assertTest($error === null, $error?->getMessage() ?? 'Erreur inattendue.');
    assertTest($pdo->insertedMigrations === [], 'Une migration déjà inscrite a été réenregistrée.');
    assertTest(
        count($pdo->executedSql) === 1,
        'Le runner a exécuté du SQL métier pour une migration déjà inscrite.'
    );
};

$failures = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[OK] {$name}" . PHP_EOL;
    } catch (Throwable $exception) {
        $failures++;
        echo "[ÉCHEC] {$name} : {$exception->getMessage()}" . PHP_EOL;
    }
}

echo sprintf(
    'Résultat : %d/%d tests réussis.' . PHP_EOL,
    count($tests) - $failures,
    count($tests)
);
exit($failures === 0 ? 0 : 1);
