<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Scan\ScanReader;
use App\Scan\ScanReaderException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Lecteur de scans des tests PHP : renvoie les pages préparées par le test.
 *
 * Statique, car le client de test redémarre le noyau à chaque requête.
 */
final class FakeScanReader implements ScanReader
{
    /** Image PNG de 1 pixel. */
    public const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\0\0\0\0:~\x9bU\0\0\0\nIDATx\x9cc`\0\0\0\x02\0\x01H\xaf\xa4q\0\0\0\0IEND\xaeB`\x82";

    /** @var list<array<string, mixed>>|ScanReaderException */
    private static array|ScanReaderException $next = [];

    /** @var list<array{layout: string, seed: int, exam: int, file: string, images: string|null}> */
    public static array $calls = [];

    /** @param list<array<string, mixed>>|ScanReaderException $pages */
    public static function willReturn(array|ScanReaderException $pages): void
    {
        self::$next = $pages;
        self::$calls = [];
    }

    public function read(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir = null): array
    {
        self::$calls[] = ['layout' => $layoutPath, 'seed' => $seed, 'exam' => $examId, 'file' => $file, 'images' => $imagesDir];
        if (self::$next instanceof ScanReaderException) {
            throw self::$next;
        }
        // Comme le vrai lecteur : l'image des pages à vérifier est écrite dans le dossier demandé
        foreach (self::$next as $page) {
            if (null !== $imagesDir && \is_string($page['image'] ?? null)) {
                (new Filesystem())->dumpFile($imagesDir.'/'.$page['image'], self::PNG);
            }
        }

        return self::$next;
    }
}
