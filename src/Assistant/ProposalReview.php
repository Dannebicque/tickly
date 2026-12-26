<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Entity\Exam;
use App\Entity\QuestionProposal;
use App\Entity\User;
use App\Exam\ExamImages;
use App\Exam\ExamLock;
use App\Exam\ExamStep;
use App\Exam\InvalidSubjectException;
use App\Exam\SubjectMapper;
use App\Repository\QuestionProposalRepository;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** L'enseignant a relu une proposition : les questions gardées s'ajoutent à la fin du sujet. */
final readonly class ProposalReview
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private QuestionProposalRepository $proposals,
        private SubjectMapper $subjectMapper,
        private ExamImages $images,
        private ExamLock $lock,
        private UsageRecorder $usage,
    ) {
    }

    /**
     * @param list<int> $kept positions des questions gardées dans la proposition
     *
     * @return int nombre de questions ajoutées
     *
     * @throws InvalidSubjectException rien n'est ajouté, la proposition reste à relire
     */
    public function add(QuestionProposal $proposal, array $kept, User $user): int
    {
        $exam = $proposal->getExam();
        $id = $proposal->getId();

        $this->entityManager->beginTransaction();
        try {
            // Comme l'éditeur : l'épreuve est réservée, pour n'écraser aucun enregistrement en cours
            $this->entityManager->refresh($exam, LockMode::PESSIMISTIC_WRITE);
            // Double clic : la première demande a déjà tout ajouté
            $count = null !== $this->proposals->findOneBy(['id' => $id, 'exam' => $exam]) ? $this->append($exam, $proposal->keep($kept)) : 0;
            if ($count > 0) {
                $this->entityManager->remove($proposal);
            }
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }
        $this->usage->record($user, UsageKind::AssistantQuestions, $count);

        return $count;
    }

    public function dismiss(QuestionProposal $proposal): void
    {
        $this->entityManager->remove($proposal);
        $this->entityManager->flush();
    }

    /** @param list<array<string, mixed>> $items */
    private function append(Exam $exam, array $items): int
    {
        if ($this->lock->isLocked($exam)) {
            throw new InvalidSubjectException(ExamLock::LOCKED_MESSAGE);
        }
        $before = \count($exam->getQuestions());
        $this->subjectMapper->replace($exam, [...$this->subjectMapper->toArray($exam), ...$items]);
        $problems = $this->images->problems($exam);
        if ([] !== $problems) {
            throw new InvalidSubjectException($problems[0]);
        }
        $exam->completeStep(ExamStep::Questions);
        // Les questions retirées des notes sont repérées par leur place : comme à l'import, on repart de zéro
        $exam->setQuestionCountings([]);
        $exam->touch();

        return \count($exam->getQuestions()) - $before;
    }
}
