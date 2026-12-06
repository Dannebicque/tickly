<?php

declare(strict_types=1);

namespace App\Scan;

use App\Entity\ScanFile;
use App\Entity\ScanPage;

/**
 * Les points à trancher à l'écran de vérification, construits à partir des pages lues.
 *
 * Trois sortes de points, chacun avec sa clé de décision dans ScanPage::decide() :
 * - « box:N » : case à moitié noircie (N = rang de la case dans la page), cochée ou non ;
 * - « q:N » : plusieurs cases cochées à la question N, qui n'attend qu'une réponse ;
 *   l'enseignant garde l'une d'elles ou aucune ;
 * - « id » : numéro d'élève incomplet ou ambigu, que l'enseignant recopie.
 *
 * Chaque point porte la zone de la page à montrer (`region`, en mm) et les cases à
 * entourer (`marks`), pour un extrait découpé dans l'image redressée de la page.
 */
final class ReviewCases
{
    /** Marge autour des cases concernées, en mm. */
    private const float MARGIN = 6.0;
    /** Largeur minimale de l'extrait, en mm : assez pour lire la question autour. */
    private const float MIN_WIDTH = 70.0;

    /**
     * @param list<ScanFile>              $files
     * @param \Closure(ScanPage): ?string $imageUrl adresse de l'image redressée de la page
     *
     * @return list<array<string, mixed>>
     */
    public static function of(array $files, \Closure $imageUrl): array
    {
        $cases = [];
        foreach ($files as $file) {
            foreach ($file->getPages() as $page) {
                if (ScanPageStatus::Ok === $page->getStatus() && [] !== $page->getReview()) {
                    array_push($cases, ...self::forPage($page, $imageUrl($page)));
                }
            }
        }

        return $cases;
    }

    /**
     * @param list<array<string, mixed>> $cases
     */
    public static function pendingCount(array $cases): int
    {
        return \count(array_filter($cases, static fn (array $case): bool => !$case['decided']));
    }

    /**
     * Valeur de décision acceptée pour ce point, ou null si elle ne convient pas.
     *
     * @param array<string, mixed> $case
     *
     * @return array{0: bool|int|string|null}|null
     */
    public static function validValue(array $case, mixed $value): ?array
    {
        return match ($case['type']) {
            'box' => \is_bool($value) ? [$value] : null,
            'several' => null === $value || (\is_int($value) && \in_array($value, $case['answers'], true)) ? [$value] : null,
            'id' => \is_string($value) && 1 === preg_match('/^\d{'.(int) ($case['digits'] ?? 0).'}$/', $value) ? [$value] : null,
            default => null,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function forPage(ScanPage $page, ?string $image): array
    {
        $boxes = $page->getBoxes();
        $common = [
            'pageId' => $page->getId(),
            'copy' => $page->getCopyNumber(),
            'page' => $page->getPage(),
            'file' => $page->getFile()->getOriginalName(),
            'filePage' => $page->getFilePage(),
            'image' => $image,
        ];
        $cases = [];
        $identity = false;

        foreach ($page->getReview() as $item) {
            $reason = $item['reason'] ?? null;
            $kind = $item['kind'] ?? null;
            if ('id' === $kind) {
                $identity = true;
                continue;
            }
            if ('several-answers' === $reason && \is_int($item['question'] ?? null)) {
                $question = $item['question'];
                $related = array_filter($boxes, static fn (array $b): bool => 'answer' === ($b['kind'] ?? null) && $question === ($b['question'] ?? null));
                $checked = array_filter($related, static fn (array $b): bool => 'checked' === ($b['state'] ?? null));
                $cases[] = self::make($page, 'q:'.$question, $common + [
                    'type' => 'several',
                    'question' => $question,
                    'answers' => array_values(array_map(static fn (array $b): int => (int) ($b['answer'] ?? 0), $checked)),
                ], $related, $checked);
                continue;
            }
            if ('doubtful' === $reason) {
                $index = self::boxIndex($boxes, $item);
                if (null === $index) {
                    continue;
                }
                $box = $boxes[$index];
                $neighbours = array_filter($boxes, static fn (array $b): bool => ($b['kind'] ?? null) === ($box['kind'] ?? null) && ($b['question'] ?? null) === ($box['question'] ?? null));
                $cases[] = self::make($page, 'box:'.$index, $common + [
                    'type' => 'box',
                    'kind' => $box['kind'] ?? 'answer',
                    'question' => $box['question'] ?? null,
                    'answer' => $box['answer'] ?? null,
                    'value' => $box['value'] ?? null,
                    'fill' => is_numeric($box['fill'] ?? null) ? (int) round((float) $box['fill'] * 100) : null,
                ], $neighbours, [$box]);
            }
        }

        if ($identity) {
            $grid = array_filter($boxes, static fn (array $b): bool => 'id' === ($b['kind'] ?? null));
            // Au-dessus de la grille, les cases où l'élève écrit son numéro en chiffres : on les montre aussi
            $cases[] = self::make($page, 'id', $common + [
                'type' => 'id',
                'read' => self::partialNumber($grid),
                // Nombre de chiffres de la grille imprimée (réglage de l'épreuve au moment de l'impression)
                'digits' => \count(array_unique(array_map(static fn (array $b): int => (int) ($b['digit'] ?? 0), $grid))),
            ], $grid, array_filter($grid, static fn (array $b): bool => 'empty' !== ($b['state'] ?? 'empty')), above: 10.0);
        }

        return $cases;
    }

    /**
     * @param array<string, mixed>        $case
     * @param array<array<string, mixed>> $area  cases à faire tenir dans l'extrait
     * @param array<array<string, mixed>> $marks cases à entourer
     *
     * @return array<string, mixed>
     */
    private static function make(ScanPage $page, string $key, array $case, array $area, array $marks, float $above = 0.0): array
    {
        $decided = $page->hasDecision($key);

        return ['id' => \sprintf('%d-%s', $page->getId() ?? 0, $key), 'key' => $key] + $case + [
            'region' => self::region($area, $above),
            'marks' => array_values(array_map(self::rect(...), $marks)),
            'decided' => $decided,
            'decision' => $decided ? $page->getDecisions()[$key] : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $boxes
     * @param array<string, mixed>       $item
     */
    private static function boxIndex(array $boxes, array $item): ?int
    {
        foreach ($boxes as $i => $box) {
            if ('doubtful' !== ($box['state'] ?? null)) {
                continue;
            }
            $same = true;
            foreach (['kind', 'question', 'answer', 'digit', 'value'] as $k) {
                if (($item[$k] ?? null) !== ($box[$k] ?? null)) {
                    $same = false;
                    break;
                }
            }
            if ($same) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Numéro lu colonne par colonne, « ? » là où il manque un chiffre ou s'il y en a plusieurs.
     *
     * @param array<array<string, mixed>> $grid
     */
    private static function partialNumber(array $grid): string
    {
        $columns = [];
        foreach ($grid as $box) {
            $digit = (int) ($box['digit'] ?? 0);
            $columns[$digit] ??= [];
            if ('checked' === ($box['state'] ?? null)) {
                $columns[$digit][] = (string) ($box['value'] ?? '?');
            }
        }
        ksort($columns);

        return implode('', array_map(static fn (array $values): string => 1 === \count($values) ? $values[0] : '?', $columns));
    }

    /**
     * Zone de la page (mm) qui contient les cases, avec une marge.
     *
     * @param array<array<string, mixed>> $boxes
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    private static function region(array $boxes, float $above = 0.0): array
    {
        $rects = array_map(self::rect(...), $boxes);
        if ([] === $rects) {
            return ['x' => 0.0, 'y' => 0.0, 'w' => 210.0, 'h' => 297.0];
        }
        $left = min(array_column($rects, 'x')) - self::MARGIN;
        $top = min(array_column($rects, 'y')) - self::MARGIN - $above;
        $right = max(array_map(static fn (array $r): float => $r['x'] + $r['w'], $rects)) + self::MARGIN;
        $bottom = max(array_map(static fn (array $r): float => $r['y'] + $r['h'], $rects)) + self::MARGIN;
        if ($right - $left < self::MIN_WIDTH) {
            $right = $left + self::MIN_WIDTH;
        }

        return ['x' => round(max(0.0, $left), 1), 'y' => round(max(0.0, $top), 1), 'w' => round(min(210.0, $right) - max(0.0, $left), 1), 'h' => round(min(297.0, $bottom) - max(0.0, $top), 1)];
    }

    /**
     * @param array<string, mixed> $box
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    private static function rect(array $box): array
    {
        $size = is_numeric($box['size'] ?? null) ? (float) $box['size'] : 5.0;

        return [
            'x' => round(is_numeric($box['x'] ?? null) ? (float) $box['x'] : 0.0, 2),
            'y' => round(is_numeric($box['y'] ?? null) ? (float) $box['y'] : 0.0, 2),
            'w' => $size,
            'h' => $size,
        ];
    }
}
