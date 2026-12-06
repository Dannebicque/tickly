<?php

declare(strict_types=1);

namespace App\Demo;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\SubjectMapper;
use App\Repository\ExamRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajoute à un compte les épreuves d'exemple de DemoData.
 * Les épreuves déjà présentes (même identifiant) sont laissées telles quelles.
 */
final readonly class DemoLoader
{
    public function __construct(
        private DemoData $demo,
        private ExamRepository $exams,
        private SubjectMapper $subjectMapper,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return int nombre d'épreuves ajoutées */
    public function load(User $user): int
    {
        $added = 0;
        foreach ($this->demo->exams() as $data) {
            if ($this->exams->slugExists($user, $data['slug'])) {
                continue;
            }
            $exam = (new Exam($user, $data['title']))
                ->setSlug($data['slug'])
                ->setStepsDone($data['stepsDone'])
                ->setExamDate(null === $data['date'] ? null : new \DateTimeImmutable($data['date']));
            if ($data['withSubject']) {
                $this->subjectMapper->replace($exam, $this->demo->subject());
            }
            $this->entityManager->persist($exam);
            ++$added;
        }
        $this->entityManager->flush();

        return $added;
    }
}
