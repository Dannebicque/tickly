<?php

declare(strict_types=1);

namespace App\Repository;

use App\Deposit\DepositPageState;
use App\Entity\ScanDeposit;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScanDeposit>
 */
final class ScanDepositRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScanDeposit::class);
    }

    /** @return list<ScanDeposit> les dépôts de l'enseignant, du plus récent au plus ancien */
    public function findByOwner(User $owner): array
    {
        /* @var list<ScanDeposit> */
        return $this->findBy(['owner' => $owner], ['uploadedAt' => 'DESC', 'id' => 'DESC']);
    }

    public function findOwned(User $owner, int $id): ?ScanDeposit
    {
        return $this->findOneBy(['owner' => $owner, 'id' => $id]);
    }

    /** Pages qui attendent d'être rattachées à la main, tous dépôts confondus. */
    public function pendingCount(User $owner): int
    {
        $count = 0;
        foreach ($this->findBy(['owner' => $owner]) as $deposit) {
            $count += \count($deposit->pagesIn(DepositPageState::Pending));
        }

        return $count;
    }

    /** @return list<ScanDeposit> dépôts bientôt effacés, pas encore annoncés */
    public function toWarn(\DateTimeImmutable $before): array
    {
        /* @var list<ScanDeposit> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.retentionWarnedAt IS NULL AND d.uploadedAt <= :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->getResult();
    }

    /** @return list<ScanDeposit> dépôts à effacer : délai passé et avertissement envoyé assez tôt */
    public function toErase(\DateTimeImmutable $uploadedBefore, \DateTimeImmutable $warnedBefore): array
    {
        /* @var list<ScanDeposit> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.uploadedAt <= :uploaded AND d.retentionWarnedAt <= :warned')
            ->setParameter('uploaded', $uploadedBefore)
            ->setParameter('warned', $warnedBefore)
            ->getQuery()
            ->getResult();
    }
}
