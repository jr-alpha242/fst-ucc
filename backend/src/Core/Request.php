<?php

declare(strict_types=1);

namespace FstUcc\Backend\Core;

use JsonException;

class Request
{
    private ?array $body = null;

    public function getMethod(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Retourne le chemin de la requête sans le préfixe
     * du dossier public de l'application.
     */
    public function getUri(): string
    {
        $uri = parse_url(
            $_SERVER['REQUEST_URI'] ?? '/',
            PHP_URL_PATH
        );

        if (!is_string($uri) || $uri === '') {
            return '/';
        }

        $uri = '/' . trim($uri, '/');

        $scriptName = str_replace(
            '\\',
            '/',
            $_SERVER['SCRIPT_NAME'] ?? ''
        );

        $basePath = rtrim(
            str_replace('\\', '/', dirname($scriptName)),
            '/'
        );

        if (
            $basePath !== ''
            && $basePath !== '.'
            && (
                $uri === $basePath
                || str_starts_with($uri, $basePath . '/')
            )
        ) {
            $uri = substr($uri, strlen($basePath));
        }

        $uri = '/' . trim($uri, '/');

        return $uri === '' ? '/' : $uri;
    }

    public function getQueryParams(): array
    {
        return $_GET;
    }

    public function getHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();

            if (is_array($headers)) {
                return $headers;
            }
        }

        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(
                    ' ',
                    '-',
                    ucwords(
                        strtolower(
                            str_replace('_', ' ', substr($key, 5))
                        )
                    )
                );

                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * Retourne un en-tête HTTP précis.
     */
    public function getHeader(string $name): ?string
    {
        foreach ($this->getHeaders() as $headerName => $value) {
            if (
                strcasecmp((string) $headerName, $name) === 0
                && is_string($value)
            ) {
                return trim($value);
            }
        }

        return null;
    }

    public function getContentType(): string
    {
        return strtolower(
            trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])
        );
    }

    public function getBody(): array
    {
        if ($this->body !== null) {
            return $this->body;
        }

        if ($this->getContentType() === 'application/json') {
            $content = file_get_contents('php://input');

            if ($content === false || trim($content) === '') {
                return $this->body = [];
            }

            $data = json_decode(
                $content,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($data)) {
                throw new JsonException(
                    'Le corps JSON doit contenir un objet ou un tableau.'
                );
            }

            return $this->body = $data;
        }

        return $this->body = $_POST;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $data = $this->getBody();

        return $data[$key] ?? $default;
    }

    /**
     * Retourne l'adresse IP du client.
     * REMOTE_ADDR évite de faire confiance aux en-têtes falsifiables.
     */
    public function getClientIp(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        if (!is_string($ip) || $ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return $ip;
    }

    public function isMethod(string $method): bool
    {
        return $this->getMethod() === strtoupper($method);
    }
}
