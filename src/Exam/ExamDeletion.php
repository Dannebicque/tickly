<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Print\CopyBuilder;
use App\Print\CopyGenerator;
use App\Scan\ScanFileStatus;
use App\Scan\ScanStorage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supprime une épreuve et tout ce qui s'y rattache.
 *
 * La base efface en cascade le sujet (questions, réponses, textes communs, annexes),
 * les fichiers de scans et leurs pages lues (décisions de vérification comprises) ;
 * l'identification et les réglages sont dans la ligne de l'épreuve. Les fichiers sur
 * disque sont retirés ici : copies générées et leur mise en page, images du sujet,
 * scans déposés, images des pages, copies annotées temporaires.
 *
 * Les lectures en attente s'arrêtent d'elles-mêmes : le worker ne trouve plus leur
 * fichier (ReadScanFileHandler). La liste d'élèves, partagée entre épreuves, est gardée,
 * comme les dépôts faits depuis l'accueil (ils peuvent contenir d'autres épreuves).
 */
final readonly class ExamDeletion
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ScanStorage $scans,
        private CopyGenerator $copies,
        private ExamImages $images,
    ) {
    }

    /** Ce que la suppression emporte, pour le récapitulatif avant confirmation. */
    public function summary(Exam $exam): ExamDeletionSummary
    {
        /** @var list<array{status: ScanFileStatus|string, pages: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('f.status AS status', 'COUNT(p.id) AS pages')
            ->from(ScanFile::class, 'f')
            ->leftJoin('f.pages', 'p')
            ->andWhere('f.exam = :exam')
            ->setParameter('exam', $exam)
            ->groupBy('f.id')
            ->getQuery()
            ->getResult();

        $scanPages = 0;
        $pending = 0;
        foreach ($rows as $row) {
            $scanPages += (int) $row['pages'];
            $status = $row['status'] instanceof ScanFileStatus ? $row['status'] : ScanFileStatus::from($row['status']);
            if ($status->isPending()) {
                ++$pending;
            }
        }

        return new ExamDeletionSummary(
            questions: \count($exam->getQuestions()),
            images: \count($this->images->names($exam)),
            generatedCopies: null !== $exam->getCopiesGeneratedAt() ? CopyBuilder::copyCount($exam) : 0,
            scanFiles: \count($rows),
            scanPages: $scanPages,
            pendingReadings: $pending,
            identifications: \count($exam->getCopyAssignments()) + \count($exam->getAbsences()),
        );
    }

    public function delete(Exam $exam): void
    {
        $this->removeFiles($exam);
        $this->entityManager->remove($exam);
        $this->entityManager->flush();
    }

    /** Les fichiers de l'épreuve sur disque ; la base est effacée par l'appelant. */
    public function removeFiles(Exam $exam): void
    {
        // Les scans (écriture et numéros des élèves) partent avec l'épreuve
        $this->scans->removeExam($exam);
        $this->copies->remove($exam);
        $this->images->remove($exam);
    }
}
