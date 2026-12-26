<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant;

use App\Assistant\RedirectUri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedirectUriTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function uris(): iterable
    {
        yield 'https' => ['https://claude.ai/api/mcp/auth_callback', true];
        yield 'ordinateur de l\'enseignant' => ['http://localhost:33418/callback', true];
        yield 'IPv4 locale' => ['http://127.0.0.1/callback', true];
        yield 'IPv6 locale' => ['http://[::1]:8080/callback', true];
        yield 'http distant' => ['http://exemple.fr/callback', false];
        yield 'faux localhost' => ['http://localhost.exemple.fr/callback', false];
        yield 'localhost en identifiant' => ['http://localhost@exemple.fr/callback', false];
        yield 'identifiants' => ['https://claude.ai@exemple.fr/', false];
        yield 'script' => ['javascript:alert(1)', false];
        yield 'données' => ['data:text/html,x', false];
        yield 'fragment' => ['https://exemple.fr/#x', false];
        yield 'relative' => ['/callback', false];
        yield 'retour à la ligne' => ["https://exemple.fr/\nx", false];
        yield 'barre inversée' => ['https://exemple.fr\\@claude.ai/', false];
    }

    #[DataProvider('uris')]
    public function testOnlyHttpsOrLoopbackIsAllowed(string $uri, bool $allowed): void
    {
        self::assertSame($allowed, RedirectUri::isAllowed($uri));
    }

    public function testOnlyTheLoopbackPortMayDiffer(): void
    {
        self::assertTrue(RedirectUri::matches('http://localhost:5000/cb', ['http://localhost:4000/cb']));
        self::assertTrue(RedirectUri::matches('http://[::1]:5000/cb', ['http://[::1]/cb']));
        self::assertFalse(RedirectUri::matches('http://localhost:5000/autre', ['http://localhost:4000/cb']));
        self::assertFalse(RedirectUri::matches('https://claude.ai:444/cb', ['https://claude.ai/cb']));
        self::assertFalse(RedirectUri::matches('https://claude.ai/cb/plus', ['https://claude.ai/cb']));
    }
}
