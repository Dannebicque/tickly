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
     * @param list<Question>     $questions  dans l'ordre du sujet
     * @param list<StudentGrade> $rows       dans l'ordre de la liste
     * @param float              $scale      note maximale (20, ou le total des points)
     * @param int                $unassigned copies scannées rattachées à aucun élève (à régler ou écartées)
     */
    public function __construct(
        public array $questions,
        public array $rows,
        public float $maxPoints,
        public float $scale,
        public int $unassigned,
    ) {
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

    /** @return array{mean: float, median: float, min: float, max: float, count: int, histogram: list<int>, success: list<float>} */
    public function stats(): array
    {
        $present = $this->present();
        $grades = array_map(static fn (StudentGrade $r): float => (float) $r->grade, $present);
        sort($grades);
        $count = \count($grades);
        if (0 === $count) {
            return ['mean' => 0.0, 'median' => 0.0, 'min' => 0.0, 'max' => 0.0, 'count' => 0, 'histogram' => array_fill(0, 10, 0), 'success' => []];
        }

        $histogram = array_fill(0, 10, 0);
        foreach ($grades as $grade) {
            ++$histogram[min(9, (int) floor($grade / $this->scale * 10))];
        }

        $success = [];
        foreach ($this->questions as $i => $question) {
            $sum = array_sum(array_map(static fn (StudentGrade $r): float => $r->scores[$i]->points ?? 0.0, $present));
            $max = $count * $question->getPoints();
            $success[] = $max > 0 ? max(0.0, min(100.0, round($sum / $max * 100))) : 0.0;
        }

        $middle = intdiv($count, 2);

        return [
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
