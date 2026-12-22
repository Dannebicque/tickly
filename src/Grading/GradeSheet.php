<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Question;

/**
 * Notes d'une épreuve : une ligne par élève de la liste, et les statistiques des élèves présents.
 */
final readonly class GradeSheet
{
    /**
     * @param list<Question>     $questions     dans l'ordre du sujet
     * @param list<StudentGrade> $rows          dans l'ordre de la liste
     * @param list<float>        $maxByQuestion maximum de chaque question, d'après le barème (0 si elle ne compte pas)
     * @param list<int>          $excluded      positions des questions retirées des notes
     * @param float              $scale         note maximale (20, ou le total des points)
     * @param int                $unassigned    copies scannées rattachées à aucun élève (à régler ou écartées)
     */
    public function __construct(
        public array $questions,
        public array $rows,
        public array $maxByQuestion,
        public array $excluded,
        public float $maxPoints,
        public float $scale,
        public int $unassigned,
    ) {
    }

    public function isExcluded(int $question): bool
    {
        return \in_array($question, $this->excluded, true);
    }

    /** @return list<StudentGrade> */
    public function present(): array
    {
        return array_values(array_filter($this->rows, static fn (StudentGrade $r): bool => !$r->isAbsent()));
    }

    /** @return list<StudentGrade> élèves notés sur une copie dont une page à cases n'est pas lue */
    public function incomplete(): array
    {
        return array_values(array_filter($this->rows, static fn (StudentGrade $r): bool => [] !== $r->missingPages));
    }

    /** @return array{passed: int, mean: float, median: float, min: float, max: float, count: int, histogram: list<int>, success: list<float|null>} */
    public function stats(): array
    {
        $present = $this->present();
        $grades = array_map(static fn (StudentGrade $r): float => (float) $r->grade, $present);
        sort($grades);
        $count = \count($grades);
        if (0 === $count) {
            return ['passed' => 0, 'mean' => 0.0, 'median' => 0.0, 'min' => 0.0, 'max' => 0.0, 'count' => 0, 'histogram' => array_fill(0, 10, 0), 'success' => []];
        }

        $histogram = array_fill(0, 10, 0);
        foreach ($grades as $grade) {
            ++$histogram[$this->scale > 0 ? max(0, min(9, (int) floor($grade / $this->scale * 10))) : 0];
        }

        $success = [];
        foreach ($this->maxByQuestion as $i => $maximum) {
            if ($this->isExcluded($i)) {
                $success[] = null;
                continue;
            }
            $sum = array_sum(array_map(static fn (StudentGrade $r): float => $r->scores[$i]->points ?? 0.0, $present));
            $max = $count * $maximum;
            $success[] = $max > 0 ? max(0.0, min(100.0, round($sum / $max * 100))) : 0.0;
        }

        $middle = intdiv($count, 2);

        return [
            // Élèves qui ont au moins la moitié de la note maximale
            'passed' => \count(array_filter($grades, fn (float $g): bool => $g >= $this->scale / 2)),
            'mean' => round(array_sum($grades) / $count, 2),
            'median' => 0 === $count % 2 ? ($grades[$middle - 1] + $grades[$middle]) / 2 : $grades[$middle],
            'min' => $grades[0],
            'max' => $grades[$count - 1],
            'count' => $count,
            'histogram' => $histogram,
            'success' => $success,
        ];
    }
}
