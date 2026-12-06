<?php

declare(strict_types=1);

namespace App\Scan;

/**
 * Lit les pages d'un fichier de scans (scanner/tickly_scanner).
 */
interface ScanReader
{
    /**
     * @param string      $layoutPath position des cases des copies générées (CopyGenerator::storedLayout)
     * @param string|null $imagesDir  dossier où enregistrer, redressées, les pages qui ont des points à vérifier
     *
     * @return list<array<string, mixed>> une entrée par page, voir scanner/tickly_scanner/read.py
     *
     * @throws ScanReaderException fichier illisible ou lecteur injoignable
     */
    public function read(string $layoutPath, int $seed, int $examId, string $file, ?string $imagesDir = null): array;
}
