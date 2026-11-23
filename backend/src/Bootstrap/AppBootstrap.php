<?php

namespace FstUcc\Backend\Bootstrap;

use Dotenv\Dotenv;
use FstUcc\Backend\Core\ExceptionHandler;

class AppBootstrap
{
    /**
     * Initialise l'environnement de l'application.
     */
    public static function boot(): void
    {
        // Détermination du dossier racine du backend.
        $rootPath = dirname(__DIR__, 2);

        // Chargement des variables d'environnement.
        $dotenv = Dotenv::createImmutable($rootPath);
        $dotenv->load();

        // Configuration générale des erreurs PHP.
        error_reporting(E_ALL);

        $debug = filter_var(
            $_ENV['APP_DEBUG'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');

        // Activation du gestionnaire global des exceptions.
        ExceptionHandler::register();
    }
}