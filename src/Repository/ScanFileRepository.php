<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exam;
use App\Entity\ScanFile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScanFile>
 */
final class ScanFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScanFile::class);
    }

    /** @return list<ScanFile> les fichiers déposés pour l'épreuve, pages comprises, du plus ancien au plus récent */
    public function findByExam(Exam $exam): array
    {
        /* @var list<ScanFile> */
        return $this->createQueryBuilder('f')
            ->addSelect('p')
            ->leftJoin('f.pages', 'p')
            ->andWhere('f.exam = :exam')
            ->setParameter('exam', $exam)
            ->orderBy('f.uploadedAt', 'ASC')
            ->addOrderBy('f.id', 'ASC')
            ->addOrderBy('p.filePage', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
