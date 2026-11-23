<?php

namespace FstUcc\Backend\Core;

use InvalidArgumentException;
use JsonException;

class Response
{
    /**
     * Envoyer une réponse JSON.
     *
     * @throws JsonException
     */
    public static function json(
        array $data,
        int $statusCode = 200
    ): void {
        if ($statusCode < 100 || $statusCode > 599) {
            throw new InvalidArgumentException(
                'Le code HTTP doit être compris entre 100 et 599.'
            );
        }

        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE
            | JSON_PRETTY_PRINT
            | JSON_THROW_ON_ERROR
        );

        http_response_code($statusCode);

        header('Content-Type: application/json; charset=utf-8');

        echo $json;

        exit;
    }

    /**
     * Envoyer une réponse de succès.
     */
    public static function success(
        string $message,
        array $data = [],
        int $statusCode = 200
    ): void {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data
        ], $statusCode);
    }

    /**
     * Envoyer une réponse d'erreur.
     */
    public static function error(
        string $message,
        int $statusCode = 400,
        array $errors = []
    ): void {
        self::json([
            'success' => false,
            'message' => $message,
            'errors' => $errors
        ], $statusCode);
    }
}