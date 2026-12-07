<?php

declare(strict_types=1);

namespace App\Scan;

/**
 * Lit les pages d'un fichier de scans (scanner/tickly_scanner).
 */
interface ScanReader
{
    /**
     * @param string                           $layoutPath position des cases des copies générées (CopyGenerator::storedLayout)
     * @param string|null                      $imagesDir  dossier où enregistrer, redressées, les pages qui ont des points à vérifier
     * @param array{copy: int, page: int}|null $forced     pages rattachées à la main : lues comme cette page de cette copie, sans QR code
     *
     * @return list<array<string, mixed>> une entrée par page, voir scanner/tickly_scanner/read.py
     *
     * @throws ScanReaderException fichier illisible ou lecteur injoignable
     */
    public function read(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir = null, ?array $forced = null): array;

    /**
     * Dépôt depuis l'accueil : QR code de chaque page, sans savoir encore de quelle épreuve elle est.
     *
     * @param string|null $thumbsDir dossier des vignettes (PNG), sauf pour les pages blanches
     *
     * @return list<array<string, mixed>> une entrée par page : filePage, qr, markers, thumb (scanner/tickly_scanner/sort.py)
     *
     * @throws ScanReaderException
     */
    public function sort(string $file, ?string $thumbsDir = null): array;

    /**
     * Rassemble des pages (numérotées à partir de 1) dans un nouveau PDF.
     *
     * @param non-empty-list<array{file: string, page: int}> $pages
     *
     * @return int nombre de pages écrites
     *
     * @throws ScanReaderException
     */
    public function split(array $pages, string $output): int;

    /**
     * Copies annotées : chaque page redressée, avec les corrections par-dessus (scanner/tickly_scanner/annotate.py).
     *
     * @param non-empty-list<array{file: string, page: int, marks: list<array{shape: string, x: float, y: float, size: float}>, texts: list<array{x: float, y: float, text: string, size: float}>}> $pages
     *
     * @return int nombre de pages écrites
     *
     * @throws ScanReaderException
     */
    public function annotate(array $pages, string $output): int;
}
