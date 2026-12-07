<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Exam;

/**
 * Duplique une épreuve pour la réutiliser (autre classe, autre année) : sujet, mise en page,
 * barème et liste d'élèves. Ni copies générées, ni scans, ni identification, ni notes :
 * la nouvelle épreuve reprend à l'impression, avec sa propre graine de mélange.
 */
final readonly class ExamDuplicator
{
    public function __construct(
        private SubjectMapper $subjects,
        private ExamSlugger $slugger,
    ) {
    }

    public function duplicate(Exam $source): Exam
    {
        $copy = (new Exam($source->getOwner(), self::title($source->getTitle())))
            ->copySettingsFrom($source)
            ->setStudentList($source->getStudentList());
        $this->subjects->replace($copy, $this->subjects->toArray($source));

        // Sujet et mise en page déjà faits : on repart de l'impression
        foreach ([ExamStep::Questions, ExamStep::Layout] as $step) {
            if ($source->isDone($step)) {
                $copy->completeStep($step);
            }
        }
        $this->slugger->assign($copy);

        return $copy;
    }

    private static function title(string $title): string
    {
        return mb_substr($title, 0, 150 - 10).' (copie)';
    }
}
