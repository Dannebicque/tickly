<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AssistantAccess;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AssistantAccess>
 */
final class AssistantAccessRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AssistantAccess::class);
    }

    /** @return list<AssistantAccess> les assistants connectés à ce compte, les plus récents d'abord */
    public function activeOf(User $user): array
    {
        /* @var list<AssistantAccess> */
        return $this->createQueryBuilder('a')
            ->join('a.client', 'c')->addSelect('c')
            ->where('a.user = :user')
            ->andWhere('a.activatedAt IS NOT NULL')
            ->setParameter('user', $user)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
