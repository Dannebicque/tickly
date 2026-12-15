<?php

declare(strict_types=1);

namespace App\Repository;

use App\Admin\AdminAction;
use App\Entity\AdminAuditEntry;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AdminAuditEntry>
 */
final class AdminAuditEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminAuditEntry::class);
    }

    /** @return Paginator<AdminAuditEntry> les plus récentes d'abord */
    public function page(?AdminAction $action, int $page, int $perPage): Paginator
    {
        $qb = $this->createQueryBuilder('a')
            ->orderBy('a.occurredAt', 'DESC')->addOrderBy('a.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage);
        if (null !== $action) {
            $qb->andWhere('a.action = :action')->setParameter('action', $action);
        }

        return new Paginator($qb->getQuery(), false);
    }

    /** @return list<AdminAuditEntry> */
    public function forTarget(User $user, int $limit = 20): array
    {
        /* @var list<AdminAuditEntry> */
        return $this->createQueryBuilder('a')
            ->andWhere('a.target = :user')->setParameter('user', $user)
            ->orderBy('a.occurredAt', 'DESC')->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }
}
