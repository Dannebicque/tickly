<?php

declare(strict_types=1);

namespace App\Assistant;

/**
 * Adresses de retour acceptées : https, ou http vers l'ordinateur de l'enseignant (RFC 8252).
 */
final class RedirectUri
{
    private const int MAX_LENGTH = 2000;

    public static function isAllowed(string $uri): bool
    {
        if (\strlen($uri) > self::MAX_LENGTH || 1 !== preg_match('/^[\x21-\x7E]+$/', $uri) || str_contains($uri, '\\')) {
            return false;
        }
        $parts = parse_url($uri);
        if (false === $parts || '' === ($parts['host'] ?? '') || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }

        return 'https' === strtolower($parts['scheme'] ?? '') || self::isLoopback($uri);
    }

    public static function isLoopback(string $uri): bool
    {
        $parts = parse_url($uri);

        return false !== $parts && 'http' === strtolower($parts['scheme'] ?? '')
            && \in_array(strtolower($parts['host'] ?? ''), ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /**
     * Adresse identique à une adresse enregistrée. Sur l'ordinateur de l'enseignant, le port change
     * à chaque lancement : lui seul peut différer.
     *
     * @param list<string> $registered
     */
    public static function matches(string $uri, array $registered): bool
    {
        if (!self::isAllowed($uri)) {
            return false;
        }
        foreach ($registered as $candidate) {
            if ($candidate === $uri || (self::isLoopback($uri) && self::isLoopback($candidate) && self::withoutPort($candidate) === self::withoutPort($uri))) {
                return true;
            }
        }

        return false;
    }

    private static function withoutPort(string $uri): string
    {
        return (string) preg_replace('#^(http://(?:\[::1\]|[^:/?]+)):\d+#i', '$1', $uri);
    }
}
