<?php

declare(strict_types=1);

namespace App\Print;

use App\Entity\Exam;
use App\Entity\PrintJob;
use App\Repository\PrintJobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Demandes de PDF d'impression : une ligne PrintJob par épreuve et par document, traitée par le worker.
 */
final readonly class PrintJobs
{
    public function __construct(
        private PrintJobRepository $jobs,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
    ) {
    }

    public function find(Exam $exam, PrintJobKind $kind): ?PrintJob
    {
        return $this->jobs->findFor($exam, $kind);
    }

    /** Les copies sont en attente ou en cours de génération : le sujet est déjà tenu pour figé. */
    public function isGeneratingCopies(Exam $exam): bool
    {
        return true === $this->find($exam, PrintJobKind::Copies)?->isActive();
    }

    /**
     * Demande la génération des copies. Le nombre de copies demandé ne remplace celui de l'épreuve
     * qu'une fois les copies prêtes : en cas d'échec, les copies précédentes restent cohérentes.
     */
    public function requestCopies(Exam $exam, int $copies): void
    {
        $this->request($exam, PrintJobKind::Copies, $copies);
    }

    public function requestAnswerKey(Exam $exam): void
    {
        $this->request($exam, PrintJobKind::AnswerKey);
    }

    private function request(Exam $exam, PrintJobKind $kind, ?int $copies = null): void
    {
        $job = $this->find($exam, $kind);
        if (null === $job) {
            $job = new PrintJob($exam, $kind);
            $this->entityManager->persist($job);
        }
        $job->queue($copies);
        $this->entityManager->flush();
        // Le message part après l'enregistrement : le worker trouve la demande
        $this->bus->dispatch(new GeneratePrintDocument((int) $job->getId()));
    }
}
