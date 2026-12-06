<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Student;
use App\Identification\AbsenceReason;

/**
 * Résultat d'un élève : points par question (ordre du sujet), total et note, ou absence.
 */
final readonly class StudentGrade
{
    /**
     * @param list<QuestionScore> $scores par question, dans l'ordre du sujet ; vide si absent
     */
    public function __construct(
        public Student $student,
        public ?int $copy,
        public ?string $absence,
        public array $scores,
        public float $total,
        public ?float $grade,
    ) {
    }

    /**
     * Ce qui s'affiche à la place de la note d'un élève sans copie : le motif choisi par l'enseignant,
     * « Absent » une fois l'identification validée, sinon « Sans copie » (une copie reste peut-être à rattacher).
     */
    public function absenceLabel(bool $identificationDone): string
    {
        $reason = AbsenceReason::tryFrom((string) $this->absence);

        return $reason?->label() ?? ($identificationDone ? AbsenceReason::Absent->label() : 'Sans copie');
    }

    public function isAbsent(): bool
    {
        return null === $this->copy;
    }

    /** Questions à regarder : réponses contradictoires ou question rédigée sans note. */
    public function issueCount(): int
    {
        return \count(array_filter($this->scores, static fn (QuestionScore $s): bool => \in_array($s->issue, [QuestionScore::AMBIGUOUS, QuestionScore::UNGRADED], true)));
    }
}
