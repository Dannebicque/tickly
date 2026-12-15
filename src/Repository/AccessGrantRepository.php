<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AccessGrant;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccessGrant>
 */
final class AccessGrantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccessGrant::class);
    }

    /** L'accès offert en cours pour ce compte, s'il y en a un. */
    public function activeFor(User $user, \DateTimeImmutable $now = new \DateTimeImmutable()): ?AccessGrant
    {
        /** @var list<AccessGrant> $grants */
        $grants = $this->createQueryBuilder('g')
            ->andWhere('g.user = :user')->andWhere('g.revokedAt IS NULL')
            ->andWhere('g.expiresOn IS NULL OR g.expiresOn >= :today')
            ->setParameter('user', $user)
            ->setParameter('today', AccessGrant::today($now)->format('Y-m-d'))
            ->orderBy('g.grantedAt', 'DESC')
            ->getQuery()->getResult();

        return $grants[0] ?? null;
    }

    /**
     * Accès en cours de plusieurs comptes (liste des inscrits).
     *
     * @param list<User> $users
     *
     * @return array<int, AccessGrant> par identifiant de compte
     */
    public function activeForUsers(array $users, \DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        if ([] === $users) {
            return [];
        }
        /** @var list<AccessGrant> $grants */
        $grants = $this->createQueryBuilder('g')
            ->andWhere('g.user IN (:users)')->andWhere('g.revokedAt IS NULL')
            ->andWhere('g.expiresOn IS NULL OR g.expiresOn >= :today')
            ->setParameter('users', $users)
            ->setParameter('today', AccessGrant::today($now)->format('Y-m-d'))
            ->orderBy('g.grantedAt', 'ASC')
            ->getQuery()->getResult();

        $byUser = [];
        foreach ($grants as $grant) {
            $byUser[(int) $grant->getUser()->getId()] = $grant;
        }

        return $byUser;
    }

    /**
     * Accès en cours qui finissent dans les $days jours et dont la personne attend un rappel.
     *
     * @return list<AccessGrant>
     */
    public function toRemind(int $days, \DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        $today = AccessGrant::today($now);

        /* @var list<AccessGrant> */
        return $this->createQueryBuilder('g')
            ->andWhere('g.notify = true')->andWhere('g.revokedAt IS NULL')->andWhere('g.reminderSentAt IS NULL')
            ->andWhere('g.expiresOn IS NOT NULL')->andWhere('g.expiresOn >= :today')->andWhere('g.expiresOn <= :limit')
            ->setParameter('today', $today->format('Y-m-d'))
            ->setParameter('limit', $today->modify(\sprintf('+%d days', $days))->format('Y-m-d'))
            ->getQuery()->getResult();
    }

    /** @return list<AccessGrant> les plus récents d'abord */
    public function historyFor(User $user): array
    {
        /* @var list<AccessGrant> */
        return $this->findBy(['user' => $user], ['grantedAt' => 'DESC', 'id' => 'DESC']);
    }
}
