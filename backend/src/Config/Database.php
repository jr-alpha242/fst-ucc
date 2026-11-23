<?php

namespace FstUcc\Backend\Config;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    /**
     * Options communes aux connexions PDO.
     */
    private const PDO_OPTIONS = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false
    ];

    /**
     * Établit une connexion à une base de données.
     */
    private static function connect(string $databaseName): PDO
    {
        $host = self::getEnvironmentVariable('DB_HOST');
        $port = self::getEnvironmentVariable('DB_PORT');
        $username = self::getEnvironmentVariable('DB_USERNAME');
        $password = self::getEnvironmentVariable('DB_PASSWORD');

        if (!preg_match('/^[a-zA-Z0-9_]+$/', $databaseName)) {
            throw new RuntimeException(
                'Le nom de la base de données est invalide.'
            );
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $databaseName
        );

        try {
            return new PDO(
                $dsn,
                $username,
                $password,
                self::PDO_OPTIONS
            );
        } catch (PDOException $exception) {
            throw new RuntimeException(
                "Impossible de se connecter à la base {$databaseName}.",
                0,
                $exception
            );
        }
    }

    /**
     * Récupère et vérifie une variable d'environnement.
     */
    private static function getEnvironmentVariable(string $key): string
    {
        if (!array_key_exists($key, $_ENV)) {
            throw new RuntimeException(
                "La variable d'environnement {$key} est manquante."
            );
        }

        $value = $_ENV[$key];

        if (!is_string($value)) {
            throw new RuntimeException(
                "La variable d'environnement {$key} est invalide."
            );
        }

        if ($key !== 'DB_PASSWORD' && trim($value) === '') {
            throw new RuntimeException(
                "La variable d'environnement {$key} ne peut pas être vide."
            );
        }

        return $value;
    }

    /**
     * Connexion à la base métier.
     */
    public static function getMetierConnection(): PDO
    {
        $databaseName = self::getEnvironmentVariable(
            'DB_METIER_DATABASE'
        );

        return self::connect($databaseName);
    }

    /**
     * Connexion à la base d'évaluation.
     */
    public static function getEvaluationConnection(): PDO
    {
        $databaseName = self::getEnvironmentVariable(
            'DB_EVALUATION_DATABASE'
        );

        return self::connect($databaseName);
    }
}