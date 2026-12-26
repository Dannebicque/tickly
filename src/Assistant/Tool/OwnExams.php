<?php

declare(strict_types=1);

namespace App\Assistant\Tool;

use App\Assistant\ToolError;
use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamLock;
use App\Repository\ExamRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Les épreuves vues par un assistant : celles du compte, sans rien sur les élèves. */
final readonly class OwnExams
{
    public const array PARAMETER = ['type' => 'string', 'description' => 'Identifiant de l\'épreuve, donné par lister_epreuves ou creer_epreuve.'];

    public function __construct(
        private ExamRepository $exams,
        private ExamLock $lock,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function find(User $user, mixed $identifier): Exam
    {
        $exam = \is_string($identifier) ? $this->exams->findOneByOwnerAndSlug($user, $identifier) : null;

        return $exam ?? throw new ToolError('Aucune épreuve avec cet identifiant. Appelez lister_epreuves pour voir celles de l\'enseignant.');
    }

    /** @return array<string, mixed> */
    public function describe(Exam $exam): array
    {
        return [
            'epreuve' => $exam->getSlug(),
            'titre' => $exam->getTitle(),
            'date' => $exam->getExamDate()?->format('Y-m-d'),
            'questions' => \count($exam->getQuestions()),
            'points' => $exam->getTotalPoints(),
            'verrouillee' => $this->lock->isLocked($exam),
            'adresse' => $this->urls->generate('app_exam_questions', ['slug' => $exam->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }
}
