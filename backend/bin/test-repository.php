<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Core\BaseRepository;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

class TestRepository extends BaseRepository
{
    public function getAll(): array
    {
        return $this->fetchAll(
            "SELECT id, libelle FROM test_repository"
        );
    }

    public function getOne(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT id, libelle FROM test_repository WHERE id = :id",
            ['id' => $id]
        );
    }

    public function insert(string $libelle): int
    {
        return $this->executeStatement(
            "INSERT INTO test_repository (libelle) VALUES (:libelle)",
            ['libelle' => $libelle]
        );
    }

    public function getLastId(): string
    {
        return $this->lastInsertId();
    }
}

$database = Database::getMetierConnection();

try {
    $database->exec(
        "CREATE TEMPORARY TABLE test_repository (
            id INT AUTO_INCREMENT PRIMARY KEY,
            libelle VARCHAR(100) NOT NULL
        )"
    );

    $repository = new TestRepository($database);

    $affectedRows = $repository->insert('Test FST-UCC');
    echo "Insertion : " . $affectedRows . " ligne(s)" . PHP_EOL;

    echo "Dernier ID : " . $repository->getLastId() . PHP_EOL;

    echo "Enregistrement unique :" . PHP_EOL;
    print_r($repository->getOne(1));

    echo "Tous les enregistrements :" . PHP_EOL;
    print_r($repository->getAll());

    echo "Test du repository : RÉUSSI" . PHP_EOL;

} catch (Throwable $exception) {
    echo "Erreur : " . $exception->getMessage() . PHP_EOL;
    exit(1);
}