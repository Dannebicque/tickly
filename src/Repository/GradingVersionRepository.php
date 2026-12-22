<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exam;
use App\Entity\GradingVersion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GradingVersion>
 */
final class GradingVersionRepository extends ServiceEntityRepository
{
    /** Barèmes gardés par épreuve : le tout premier et les plus récents. */
    public const int KEPT = 10;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GradingVersion::class);
    }

    public function prune(Exam $exam): void
    {
        $versions = $this->findBy(['exam' => $exam], ['id' => 'DESC']);
        $extra = \array_slice($versions, self::KEPT - 1, -1);
        foreach ($extra as $version) {
            $this->getEntityManager()->remove($version);
        }
        if ([] !== $extra) {
            $this->getEntityManager()->flush();
        }
    }
}
