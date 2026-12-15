<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exam;
use App\Entity\PrintJob;
use App\Print\PrintJobKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PrintJob>
 */
final class PrintJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PrintJob::class);
    }

    public function findFor(Exam $exam, PrintJobKind $kind): ?PrintJob
    {
        return null === $exam->getId() ? null : $this->findOneBy(['exam' => $exam, 'kind' => $kind]);
    }
}
