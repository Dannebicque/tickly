<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Exam;
use App\Repository\ExamRepository;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Donne à une épreuve un identifiant lisible pour l'adresse (« derivation-controle-2 »),
 * unique parmi les épreuves de son enseignant.
 */
final readonly class ExamSlugger
{
    private const MAX_LENGTH = 60;

    public function __construct(
        private SluggerInterface $slugger,
        private ExamRepository $exams,
    ) {
    }

    public function assign(Exam $exam): void
    {
        $base = $this->slugger->slug($exam->getTitle())->lower()->truncate(self::MAX_LENGTH)->trim('-')->toString();
        if ('' === $base) {
            $base = 'epreuve';
        }

        $slug = $base;
        for ($i = 2; $this->exams->slugExists($exam->getOwner(), $slug); ++$i) {
            $slug = $base.'-'.$i;
        }

        $exam->setSlug($slug);
    }
}
