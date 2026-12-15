<?php

declare(strict_types=1);

namespace App\Print;

/**
 * Mise en page des copies générées, relevée par Typst (fichier layout.json écrit par CopyGenerator) :
 * où commence chaque copie et sur quelle page se trouve chaque case.
 *
 * Même lecture que scanner/tickly_scanner/layout.py.
 */
final readonly class CopyLayout
{
    /**
     * @param array<int, int>       $starts page absolue où commence chaque copie => numéro de copie, triées
     * @param array<int, list<int>> $boxes  numéro de copie => pages de la copie (à partir de 1) qui portent des cases
     */
    private function __construct(
        private array $starts,
        private array $boxes,
    ) {
    }

    public static function fromFile(?string $path): ?self
    {
        if (null === $path || !is_file($path)) {
            return null;
        }
        $layout = json_decode((string) file_get_contents($path), true);
        if (!\is_array($layout) || !\is_array($layout['copies'] ?? null) || !\is_array($layout['boxes'] ?? null)) {
            return null;
        }

        $starts = [];
        foreach ($layout['copies'] as $copy) {
            // Typst donne le numéro de copie tel qu'imprimé (« 0012 »)
            if (\is_array($copy) && is_numeric($copy['copy'] ?? null) && is_numeric($copy['page'] ?? null)) {
                $starts[(int) $copy['page']] = (int) $copy['copy'];
            }
        }
        if ([] === $starts) {
            return null;
        }
        ksort($starts);

        $boxes = array_fill_keys(array_values($starts), []);
        foreach ($layout['boxes'] as $box) {
            $absolute = \is_array($box) && is_numeric($box['page'] ?? null) ? (int) $box['page'] : 0;
            $copy = null;
            $first = 0;
            foreach ($starts as $start => $number) {
                if ($start > $absolute) {
                    break;
                }
                [$first, $copy] = [$start, $number];
            }
            if (null !== $copy) {
                $boxes[$copy][$absolute - $first + 1] = true;
            }
        }

        return new self($starts, array_map(static function (array $pages): array {
            $pages = array_keys($pages);
            sort($pages);

            return $pages;
        }, $boxes));
    }

    /**
     * Nombre de pages de chaque copie jusqu'à la dernière qui porte des cases (au moins une).
     *
     * @return array<int, int> numéro de copie => nombre de pages
     */
    public function pagesPerCopy(): array
    {
        return array_map(static fn (array $pages): int => [] === $pages ? 1 : max($pages), $this->boxes);
    }

    /**
     * Pages de chaque copie qui portent des cases : celles dont l'absence fait perdre des réponses
     * (énoncé sans QR code, verso blanc ou annexe n'y figurent pas).
     *
     * @return array<int, list<int>> numéro de copie => pages, à partir de 1
     */
    public function answerPages(): array
    {
        return $this->boxes;
    }

    /** @return list<int> numéros des copies, dans l'ordre d'impression */
    public function copies(): array
    {
        return array_values($this->starts);
    }
}
