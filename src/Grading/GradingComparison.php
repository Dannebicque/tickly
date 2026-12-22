<?php

declare(strict_types=1);

namespace App\Grading;

/**
 * Notes d'une même épreuve avec deux barèmes : celui enregistré et celui à l'essai.
 */
final readonly class GradingComparison
{
    public function __construct(
        public GradeSheet $before,
        public GradeSheet $after,
    ) {
    }

    /**
     * Élèves dont la note change, dans l'ordre de la liste.
     *
     * @return list<array{before: StudentGrade, after: StudentGrade, difference: float}>
     */
    public function changes(): array
    {
        $changes = [];
        foreach ($this->before->rows as $i => $before) {
            $after = $this->after->rows[$i];
            if (null === $before->grade || null === $after->grade) {
                continue;
            }
            $difference = round($after->grade - $before->grade, 4);
            if (0.0 !== $difference + 0.0) {
                $changes[] = ['before' => $before, 'after' => $after, 'difference' => $difference];
            }
        }

        return $changes;
    }

    /** Les deux barèmes ne notent pas sur le même total : les écarts entre notes ne se comparent pas directement. */
    public function scaleChanges(): bool
    {
        return abs($this->before->scale - $this->after->scale) > 1e-6;
    }
}
