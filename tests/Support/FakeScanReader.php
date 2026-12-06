<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Scan\ScanReader;
use App\Scan\ScanReaderException;

/**
 * Lecteur de scans des tests PHP : renvoie les pages préparées par le test.
 *
 * Statique, car le client de test redémarre le noyau à chaque requête.
 */
final class FakeScanReader implements ScanReader
{
    /** @var list<array<string, mixed>>|ScanReaderException */
    private static array|ScanReaderException $next = [];

    /** @var list<array{layout: string, seed: int, exam: int, file: string}> */
    public static array $calls = [];

    /** @param list<array<string, mixed>>|ScanReaderException $pages */
    public static function willReturn(array|ScanReaderException $pages): void
    {
        self::$next = $pages;
        self::$calls = [];
    }

    public function read(string $layoutPath, int $seed, int $examId, string $file): array
    {
        self::$calls[] = ['layout' => $layoutPath, 'seed' => $seed, 'exam' => $examId, 'file' => $file];
        if (self::$next instanceof ScanReaderException) {
            throw self::$next;
        }

        return self::$next;
    }
}
