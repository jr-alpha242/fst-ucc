<?php

declare(strict_types=1);

namespace FstUcc\Backend\Core;

use InvalidArgumentException;
use LogicException;

class Router
{
    private const ALLOWED_METHODS = [
        'GET',
        'POST',
        'PUT',
        'PATCH',
        'DELETE'
    ];

    private array $routes = [];

    private Request $request;

    private $csrfValidator = null;

    private $authenticationValidator = null;

    private $authorizationValidator = null;

    public function __construct(?Request $request = null)
    {
        $this->request = $request ?? new Request();
    }

    /**
     * Configure le contrôle CSRF.
     */
    public function setCsrfValidator(callable $validator): void
    {
        $this->csrfValidator = $validator;
    }

    /**
     * Configure le contrôle d'authentification.
     */
    public function setAuthenticationValidator(
        callable $validator
    ): void {
        $this->authenticationValidator = $validator;
    }

    public function setAuthorizationValidator(callable $validator): void
    {
        $this->authorizationValidator = $validator;
    }

    private function normalizeUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            return '/';
        }

        $path = '/' . trim($path, '/');

        return $path === '' ? '/' : $path;
    }

    public function add(
        string $method,
        string $uri,
        callable $handler,
        bool $requiresAuthentication = false,
        array $allowedRoles = [],
        ?string $requiredPermission = null
    ): void {
        $method = strtoupper($method);

        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException(
                'Methode HTTP non prise en charge : ' . $method
            );
        }

        $uri = $this->normalizeUri($uri);

        if (isset($this->routes[$method][$uri])) {
            throw new LogicException(
                'Cette route est deja enregistree : '
                . $method . ' ' . $uri
            );
        }

        $this->routes[$method][$uri] = [
            'handler' => $handler,
            'requires_authentication' => $requiresAuthentication,
            'allowed_roles' => $allowedRoles,
            'required_permission' => $requiredPermission
        ];
    }

    public function get(
        string $uri,
        callable $handler,
        bool $requiresAuthentication = false,
        array $allowedRoles = [],
        ?string $requiredPermission = null
    ): void {
        $this->add(
            'GET',
            $uri,
            $handler,
            $requiresAuthentication,
            $allowedRoles,
            $requiredPermission
        );
    }

    public function post(
        string $uri,
        callable $handler,
        bool $requiresAuthentication = false,
        array $allowedRoles = [],
        ?string $requiredPermission = null
    ): void {
        $this->add(
            'POST',
            $uri,
            $handler,
            $requiresAuthentication,
            $allowedRoles,
            $requiredPermission
        );
    }

    public function put(
        string $uri,
        callable $handler,
        bool $requiresAuthentication = false,
        array $allowedRoles = [],
        ?string $requiredPermission = null
    ): void {
        $this->add(
            'PUT',
            $uri,
            $handler,
            $requiresAuthentication,
            $allowedRoles,
            $requiredPermission
        );
    }

    public function patch(
        string $uri,
        callable $handler,
        bool $requiresAuthentication = false,
        array $allowedRoles = [],
        ?string $requiredPermission = null
    ): void {
        $this->add(
            'PATCH',
            $uri,
            $handler,
            $requiresAuthentication,
            $allowedRoles,
            $requiredPermission
        );
    }

    public function delete(
        string $uri,
        callable $handler,
        bool $requiresAuthentication = false,
        array $allowedRoles = [],
        ?string $requiredPermission = null
    ): void {
        $this->add(
            'DELETE',
            $uri,
            $handler,
            $requiresAuthentication,
            $allowedRoles,
            $requiredPermission
        );
    }

    /**
     * Vérifie l'authentification des routes privées.
     */
    private function verifyAuthentication(): void
    {
        if (!is_callable($this->authenticationValidator)) {
            Response::error(
                'Le contrôle d authentification n est pas configure.',
                500
            );
        }

        ($this->authenticationValidator)($this->request);
    }

    private function verifyAuthorization(
        array $allowedRoles,
        ?string $requiredPermission
    ): void
    {
        if ($allowedRoles === [] && $requiredPermission === null) {
            return;
        }

        if (!is_callable($this->authorizationValidator)) {
            Response::error(
                'Le contrôle des habilitations n est pas configure.',
                500
            );
        }

        ($this->authorizationValidator)(
            $this->request,
            $allowedRoles,
            $requiredPermission
        );
    }

    /**
     * Vérifie le jeton CSRF avant toute opération modificatrice.
     */
    private function verifyCsrfProtection(): void
    {
        if (!is_callable($this->csrfValidator)) {
            Response::error(
                'La protection CSRF n est pas configuree.',
                500
            );
        }

        ($this->csrfValidator)($this->request);
    }

    public function dispatch(): void
    {
        $method = $this->request->getMethod();
        $uri = $this->request->getUri();

        $route = $this->routes[$method][$uri] ?? null;

        if ($route !== null) {

            // Vérification de l'authentification si nécessaire.
            if ($route['requires_authentication']) {
                $this->verifyAuthentication();
                $this->verifyAuthorization(
                    $route['allowed_roles'],
                    $route['required_permission']
                );
            }

            // Vérification CSRF pour les méthodes modificatrices.
            if ($method !== 'GET') {
                $this->verifyCsrfProtection();
            }

            call_user_func(
                $route['handler'],
                $this->request
            );

            return;
        }

        $allowedMethods = [];

        foreach ($this->routes as $registeredMethod => $routes) {
            if (isset($routes[$uri])) {
                $allowedMethods[] = $registeredMethod;
            }
        }

        if (empty($allowedMethods)) {
            Response::error('Route introuvable.', 404);
        }

        header('Allow: ' . implode(', ', $allowedMethods));

        Response::error(
            'Methode HTTP non autorisee.',
            405
        );
    }
}
