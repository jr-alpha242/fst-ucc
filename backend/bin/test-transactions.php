<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Core\BaseRepository;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

class TransactionTestRepository extends BaseRepository
{
    public function insert(string $libelle): int
    {
        return $this->executeStatement(
            "INSERT INTO test_transactions (libelle) VALUES (:libelle)",
            ['libelle' => $libelle]
        );
    }

    public function countRecords(): int
    {
        $result = $this->fetchOne(
            "SELECT COUNT(*) AS total FROM test_transactions"
        );

        return (int) $result['total'];
    }

    public function testCommit(): void
    {
        $this->beginTransaction();

        try {
            $this->insert('Enregistrement validé');

            $this->commit();

        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    public function testRollback(): void
    {
        $this->beginTransaction();

        try {
            $this->insert('Enregistrement annulé');

            $this->rollback();

        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }
}

$database = Database::getMetierConnection();

try {
    $database->exec(
        "CREATE TEMPORARY TABLE test_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            libelle VARCHAR(100) NOT NULL
        ) ENGINE=InnoDB"
    );

    $repository = new TransactionTestRepository($database);

    echo "Test COMMIT..." . PHP_EOL;

    $repository->testCommit();

    echo "Nombre après COMMIT : "
        . $repository->countRecords() . PHP_EOL;

    echo "Test ROLLBACK..." . PHP_EOL;

    $repository->testRollback();

    echo "Nombre après ROLLBACK : "
        . $repository->countRecords() . PHP_EOL;

    if ($repository->countRecords() !== 1) {
        throw new RuntimeException(
            'Le résultat des transactions est incorrect.'
        );
    }

    echo "Transactions : TEST RÉUSSI" . PHP_EOL;

} catch (Throwable $exception) {
    echo "Erreur : " . $exception->getMessage() . PHP_EOL;
    exit(1);
}