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

    /** @var list<array<string, mixed>>|ScanReaderException */
    private static array|ScanReaderException $nextSort = [];

    /** @var list<array{layout: string, seed: int, exam: int, file: string, images: string|null, forced: array{copy: int, page: int}|null}> */
    public static array $calls = [];

    /** @var list<array{pages: list<array{file: string, page: int}>, output: string}> */
    public static array $splits = [];

    /** Appelé pendant la lecture, après l'écriture des images : simule ce qui arrive entre-temps. */
    public static ?\Closure $whileReading = null;

    /** @param list<array<string, mixed>>|ScanReaderException $pages */
    public static function willReturn(array|ScanReaderException $pages): void
    {
        self::$next = $pages;
        self::$calls = [];
        self::$whileReading = null;
        self::$annotations = [];
    }

    /**
     * Résultat du tri d'un dépôt depuis l'accueil.
     *
     * @param list<array<string, mixed>>|ScanReaderException $pages
     */
    public static function willSort(array|ScanReaderException $pages): void
    {
        self::$nextSort = $pages;
        self::$splits = [];
        self::$calls = [];
    }

    /**
     * Pages rassemblées par split() depuis willSort().
     *
     * @phpstan-impure change à chaque requête du client de test
     *
     * @return list<array{pages: list<array{file: string, page: int}>, output: string}>
     */
    public static function splits(): array
    {
        return self::$splits;
    }

    public function sort(string $file, ?string $thumbsDir = null): array
    {
        if (self::$nextSort instanceof ScanReaderException) {
            throw self::$nextSort;
        }
        foreach (self::$nextSort as $page) {
            if (null !== $thumbsDir && \is_string($page['thumb'] ?? null)) {
                (new Filesystem())->dumpFile($thumbsDir.'/'.$page['thumb'], self::PNG);
            }
        }

        return self::$nextSort;
    }

    public function split(array $pages, string $output): int
    {
        self::$splits[] = ['pages' => $pages, 'output' => $output];
        (new Filesystem())->dumpFile($output, '%PDF-1.7 pages triées');

        return \count($pages);
    }

    /** @var list<array{pages: list<array<string, mixed>>, output: string}> */
    public static array $annotations = [];

    public function annotate(array $pages, string $output): int
    {
        self::$annotations[] = ['pages' => $pages, 'output' => $output];
        (new Filesystem())->dumpFile($output, '%PDF-1.7 copie annotée');

        return \count($pages);
    }

    public function read(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir = null, ?array $forced = null): array
    {
        self::$calls[] = ['layout' => $layoutPath, 'seed' => $seed, 'exam' => $examId, 'file' => $file, 'images' => $imagesDir, 'forced' => $forced];
        if (self::$next instanceof ScanReaderException) {
            throw self::$next;
        }
        // Comme le vrai lecteur : l'image des pages à vérifier est écrite dans le dossier demandé
        foreach (self::$next as $page) {
            if (null !== $imagesDir && \is_string($page['image'] ?? null)) {
                (new Filesystem())->dumpFile($imagesDir.'/'.$page['image'], self::PNG);
            }
        }
        if (null !== self::$whileReading) {
            (self::$whileReading)();
        }

        return self::$next;
    }
}
