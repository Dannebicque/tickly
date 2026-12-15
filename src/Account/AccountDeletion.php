<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Exam\ExamDeletion;
use App\Repository\ExamRepository;
use App\Scan\ScanStorage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supprime un compte et tout ce qui lui appartient (RGPD, droit à l'effacement).
 *
 * La base efface en cascade épreuves, sujets, scans lus, listes d'élèves et dépôts ;
 * les fichiers (copies générées, images des sujets, scans déposés, images des pages, vignettes) sont retirés ici.
 */
final readonly class AccountDeletion
{
    public function __construct(
        private ExamRepository $exams,
        private ScanStorage $scans,
        private ExamDeletion $examDeletion,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function delete(User $user): void
    {
        foreach ($this->exams->findBy(['owner' => $user]) as $exam) {
            $this->examDeletion->removeFiles($exam);
        }
        $this->scans->removeOwnerDeposits($user);

        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }
}
