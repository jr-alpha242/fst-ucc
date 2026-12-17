<?php

declare(strict_types=1);

namespace FstUcc\Backend\Core;

final class CorsPolicy
{
    public static function allowsOrigin(?string $origin, string $allowedOrigin): bool
    {
        $normalizedOrigin = self::normalizeOrigin($origin);
        $normalizedAllowedOrigin = self::normalizeOrigin($allowedOrigin);

        return $normalizedOrigin !== null
            && $normalizedAllowedOrigin !== null
            && hash_equals($normalizedAllowedOrigin, $normalizedOrigin);
    }

    public static function handle(string $allowedOrigin): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $allowed = self::allowsOrigin(
            is_string($origin) ? $origin : null,
            $allowedOrigin
        );

        if ($allowed && is_string($origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Accept, Content-Type, X-CSRF-Token');
            header('Access-Control-Max-Age: 600');
            header('Vary: Origin');
        }

        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code($allowed ? 204 : 403);
            exit;
        }
    }

    private static function normalizeOrigin(?string $origin): ?string
    {
        if ($origin === null || trim($origin) !== $origin || $origin === '') {
            return null;
        }

        $parts = parse_url($origin);
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || array_key_exists('user', $parts)
            || array_key_exists('pass', $parts)
            || array_key_exists('query', $parts)
            || array_key_exists('fragment', $parts)
            || (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/')
        ) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        if ($port === ($scheme === 'https' ? 443 : 80)) {
            $port = null;
        }

        return $scheme . '://' . $host . ($port === null ? '' : ':' . $port);
    }
}
