<?php

declare(strict_types=1);

namespace App\Identification;

use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Scan\ScanPageStatus;

/**
 * Les copies présentes dans les scans d'une épreuve, avec le numéro d'élève lu sur chacune.
 *
 * Le numéro vient de la page qui porte la grille d'identification : celui que l'enseignant a saisi
 * à la vérification s'il y en a un, sinon celui lu dans la grille.
 */
final class CopySheets
{
    /** Marge gauche de la copie et écart entre les champs « Nom, Prénom » et la grille, en mm (templates/typst/epreuve.typ). */
    private const float MARGIN = 8.0;
    private const float GAP = 5.0;

    /**
     * @param iterable<ScanFile> $files
     *
     * @return array<int, array{read: ?string, page: ?ScanPage, region: ?array{x: float, y: float, w: float, h: float}}> par numéro de copie, dans l'ordre
     */
    public static function of(iterable $files): array
    {
        $sheets = [];
        foreach ($files as $file) {
            foreach ($file->getPages() as $page) {
                $copy = $page->getCopyNumber();
                if (ScanPageStatus::Ok !== $page->getStatus() || null === $copy) {
                    continue;
                }
                $sheets[$copy] ??= ['read' => null, 'page' => null, 'region' => null];
                $grid = array_filter($page->getBoxes(), static fn (array $box): bool => 'id' === ($box['kind'] ?? null));
                if ([] === $grid) {
                    continue;
                }
                $decided = $page->hasDecision('id') ? $page->getDecisions()['id'] : null;
                $sheets[$copy] = [
                    'read' => $page->hasDecision('id') ? (\is_string($decided) ? $decided : null) : $page->getStudentNumber(),
                    'page' => $page,
                    'region' => self::nameRegion($grid),
                ];
            }
        }
        ksort($sheets);

        return $sheets;
    }

    /**
     * Zone « Nom, Prénom » écrite par l'élève : à gauche de la grille du numéro, sur sa hauteur.
     *
     * @param array<array<string, mixed>> $grid
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    private static function nameRegion(array $grid): array
    {
        $left = min(array_map(static fn (array $b): float => (float) ($b['x'] ?? 0), $grid));
        $top = min(array_map(static fn (array $b): float => (float) ($b['y'] ?? 0), $grid));

        return ['x' => self::MARGIN, 'y' => max(0.0, $top - 13.0), 'w' => max(40.0, $left - self::GAP - self::MARGIN), 'h' => 40.0];
    }
}
