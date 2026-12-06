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

    /** @return list<ScanFile> fichiers bientôt effacés, pas encore annoncés */
    public function toWarn(\DateTimeImmutable $before): array
    {
        /* @var list<ScanFile> */
        return $this->createQueryBuilder('f')
            ->addSelect('e', 'o')
            ->join('f.exam', 'e')
            ->join('e.owner', 'o')
            ->andWhere('f.erasedAt IS NULL AND f.retentionWarnedAt IS NULL AND f.uploadedAt <= :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->getResult();
    }

    /** @return list<ScanFile> fichiers à effacer : délai passé et avertissement envoyé assez tôt */
    public function toErase(\DateTimeImmutable $uploadedBefore, \DateTimeImmutable $warnedBefore): array
    {
        /* @var list<ScanFile> */
        return $this->createQueryBuilder('f')
            ->andWhere('f.erasedAt IS NULL AND f.uploadedAt <= :uploaded AND f.retentionWarnedAt <= :warned')
            ->setParameter('uploaded', $uploadedBefore)
            ->setParameter('warned', $warnedBefore)
            ->getQuery()
            ->getResult();
    }
}
