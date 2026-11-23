<?php

namespace FstUcc\Backend\Core;

class Controller
{
    /**
     * Instance de la requête HTTP.
     */
    protected Request $request;

    /**
     * Initialiser le contrôleur avec une requête.
     */
    public function __construct(?Request $request = null)
    {
        $this->request = $request ?? new Request();
    }

    /**
     * Récupérer l'instance de la requête.
     */
    protected function getRequest(): Request
    {
        return $this->request;
    }

    /**
     * Envoyer une réponse JSON de succès.
     */
    protected function success(
        string $message,
        array $data = [],
        int $statusCode = 200
    ): void {
        Response::success(
            $message,
            $data,
            $statusCode
        );
    }

    /**
     * Envoyer une réponse JSON d'erreur.
     */
    protected function error(
        string $message,
        int $statusCode = 400,
        array $errors = []
    ): void {
        Response::error(
            $message,
            $statusCode,
            $errors
        );
    }
}