<?php

declare(strict_types=1);

namespace App\Print;

use App\Entity\PrintJob;
use App\Exam\ExamStep;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Prépare un PDF d'impression dans le worker : toutes les copies (puis leur corrigé), ou le corrigé seul.
 *
 * Pas de nouvel essai automatique : un échec vient presque toujours du sujet (formule, image), il est
 * affiché à l'étape Impression et l'enseignant relance après correction.
 */
#[AsMessageHandler]
final readonly class GeneratePrintDocumentHandler
{
    public const string FAILED_MESSAGE = 'Le PDF n\'a pas pu être préparé. Vérifiez les formules et les images du sujet, puis relancez. Si le problème continue, signalez-le en indiquant le nom de l\'épreuve.';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CopyGenerator $copies,
        private LoggerInterface $logger,
        private UsageRecorder $usage,
    ) {
    }

    public function __invoke(GeneratePrintDocument $message): void
    {
        $job = $this->entityManager->find(PrintJob::class, $message->printJobId);
        // Demande remplacée, épreuve supprimée, ou déjà traitée
        if (null === $job || PrintJobStatus::Queued !== $job->getStatus()) {
            return;
        }
        $exam = $job->getExam();
        $job->start();
        $this->entityManager->flush();
        $copyCount = $exam->getSettings()->copies;

        try {
            if (PrintJobKind::Copies === $job->getKind()) {
                if (null !== $job->getCopies()) {
                    $exam->getSettings()->copies = $job->getCopies();
                }
                $this->copies->generate($exam);
                $this->usage->record($exam->getOwner(), UsageKind::CopiesGenerated, $exam->getSettings()->copies);
                $exam->completeStep(ExamStep::Print);
                $this->entityManager->remove($job);
                $this->entityManager->flush();
                // Le corrigé suit aussitôt, affiché « en préparation » : il est prêt quand l'enseignant le demande
                $this->clearAnswerKeyJob($exam->getId());
                $job = new PrintJob($exam, PrintJobKind::AnswerKey);
                $job->start();
                $this->entityManager->persist($job);
                $this->entityManager->flush();
            } elseif (null === $this->copies->storedPdf($exam)) {
                $job->fail('Les copies ne sont plus à jour : générez-les à nouveau, le corrigé suivra.');
                $this->entityManager->flush();

                return;
            }

            $this->copies->storeAnswerKey($exam);
            $this->entityManager->remove($job);
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Préparation du PDF ({kind}) de l\'épreuve {exam} impossible : {message}', [
                'kind' => $job->getKind()->value, 'exam' => $exam->getId(), 'message' => $e->getMessage(), 'exception' => $e,
            ]);
            if (!$this->entityManager->isOpen()) {
                throw $e;
            }
            // Le nombre de copies demandé n'est gardé qu'avec des copies prêtes
            if (PrintJobKind::Copies === $job->getKind()) {
                $exam->getSettings()->copies = $copyCount;
            }
            $job->fail(self::FAILED_MESSAGE);
            $this->entityManager->flush();
        }
    }

    /** Une ancienne demande de corrigé (échouée) n'a plus de sens : le corrigé est refait avec les copies. */
    private function clearAnswerKeyJob(?int $examId): void
    {
        $this->entityManager->createQuery('DELETE FROM App\Entity\PrintJob j WHERE j.exam = :exam AND j.kind = :kind')
            ->setParameters(['exam' => $examId, 'kind' => PrintJobKind::AnswerKey->value])
            ->execute();
    }
}
