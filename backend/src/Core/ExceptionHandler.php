<?php

namespace FstUcc\Backend\Core;

use JsonException;
use Throwable;

class ExceptionHandler
{
    public static function register(): void
    {
        set_exception_handler([self::class, 'handle']);
    }

    public static function handle(Throwable $exception): void
    {
        error_log(
            sprintf(
                "[FST-UCC] %s dans %s à la ligne %d\n%s",
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
                $exception->getTraceAsString()
            )
        );

        // Une erreur de syntaxe JSON est une erreur du client.
        if ($exception instanceof JsonException) {
            Response::error(
                'Le JSON envoyé est invalide.',
                400
            );

            return;
        }

        $debug = filter_var(
            $_ENV['APP_DEBUG'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        $message = $debug
            ? $exception->getMessage()
            : 'Une erreur interne est survenue.';

        Response::error($message, 500);
    }
}