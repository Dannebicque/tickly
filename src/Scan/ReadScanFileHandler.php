<?php

declare(strict_types=1);

namespace App\Scan;

use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Exam\ExamStep;
use App\Print\CopyGenerator;
use App\Repository\ExamRepository;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

/**
 * Lit un fichier déposé et range le résultat de chaque page.
 *
 * Un fichier illisible n'arrête pas les autres : il est marqué « illisible » avec une
 * explication. Si le service de lecture ne répond pas, Messenger réessaie plus tard.
 */
#[AsMessageHandler]
final readonly class ReadScanFileHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ScanStorage $storage,
        private ScanReader $reader,
        private CopyGenerator $copies,
        private ExamRepository $exams,
        private UsageRecorder $usage,
    ) {
    }

    public function __invoke(ReadScanFile $message): void
    {
        $file = $this->entityManager->find(ScanFile::class, $message->scanFileId);
        // Fichier supprimé entre-temps, ou déjà lu
        if (null === $file || !$file->getStatus()->isPending()) {
            return;
        }
        $exam = $file->getExam();

        $layout = $this->copies->storedLayout($exam);
        if (null === $layout) {
            $file->markFailed('Les copies ont changé depuis l\'impression : générez-les à nouveau, imprimez-les, puis déposez les nouveaux scans.');
            $this->entityManager->flush();

            return;
        }

        $file->startReading();
        $this->entityManager->flush();
        $this->storage->removeImages($file);

        try {
            $pages = $this->reader->read($layout, $exam->getShuffleSeed(), (int) $exam->getId(), $this->storage->path($file), $this->storage->imagesDirectory($file), $file->getForced());
        } catch (ScanReaderException $e) {
            if (!$e->isFileProblem()) {
                // Le fichier reste en attente : Messenger réessaie, l'enseignant peut aussi relancer
                $file->requeue($e->getMessage());
                $this->entityManager->flush();

                throw new RecoverableMessageHandlingException($e->getMessage(), previous: $e);
            }
            $file->markFailed($e->getMessage());
            $this->entityManager->flush();

            return;
        }

        // Épreuve supprimée pendant la lecture : on retire les images que le lecteur vient d'écrire
        if (!$this->exams->stillExists($exam)) {
            $this->storage->removeExam($exam);

            return;
        }

        foreach ($pages as $result) {
            $file->addPage(ScanPage::fromReading($file, $result));
        }
        $file->markRead();
        $this->usage->record($exam->getOwner(), UsageKind::PagesRead, \count($pages));
        if ($file->getPages()->exists(static fn (int $i, ScanPage $page): bool => ScanPageStatus::Ok === $page->getStatus())) {
            $exam->completeStep(ExamStep::Scans);
        }
        $this->entityManager->flush();
    }
}
