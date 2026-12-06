<?php

declare(strict_types=1);

namespace App\Exam;

/**
 * Une épreuve, telle que l'affichent les maquettes.
 *
 * Objet de lecture provisoire : il deviendra une entité Doctrine quand le
 * modèle de données sera arrêté.
 */
final readonly class Exam
{
    /**
     * @param int $stepsDone nombre d'étapes terminées, de 0 (brouillon) à 7 (terminée)
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $studentList,
        public int $studentCount,
        public string $date,
        public int $stepsDone,
    ) {
    }

    public function isFinished(): bool
    {
        return $this->stepsDone >= ExamStep::count();
    }

    /** L'étape en cours, ou la dernière si l'épreuve est terminée. */
    public function currentStep(): ExamStep
    {
        return ExamStep::cases()[min($this->stepsDone, ExamStep::count() - 1)];
    }

    /** @return 'done'|'next'|'todo' */
    public function stepState(ExamStep $step): string
    {
        return match (true) {
            $step->index() < $this->stepsDone => 'done',
            $step->index() === $this->stepsDone => 'next',
            default => 'todo',
        };
    }

    public function isDone(ExamStep $step): bool
    {
        return $step->index() < $this->stepsDone;
    }
}
