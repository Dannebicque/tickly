<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\AccessGrant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Lecture des inscrits pour l'administration.
 *
 * Seul endroit de l'administration qui touche aux épreuves, et seulement pour les compter :
 * aucun titre, aucune question, aucun élève n'en sort (voir AdminIsolationTest).
 */
final readonly class UserDirectory
{
    public const int PER_PAGE = 50;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return array{rows: list<UserRow>, total: int}
     */
    public function search(string $query, UserFilter $filter, UserSort $sort, bool $descending, int $page, \DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('u', '(SELECT COUNT(e.id) FROM App\Entity\Exam e WHERE e.owner = u) AS exams')
            ->from(User::class, 'u');
        $this->applyCriteria($qb, $query, $filter, $now);

        $direction = $descending ? 'DESC' : 'ASC';
        match ($sort) {
            UserSort::Name => $qb->addSelect('LOWER(u.displayName) AS HIDDEN sortName')->orderBy('sortName', $direction),
            UserSort::Email => $qb->orderBy('u.email', $direction),
            UserSort::CreatedAt => $qb->orderBy('u.createdAt', $direction),
            // Jamais connecté : en dernier dans les deux sens
            UserSort::LastLogin => $qb->addSelect('CASE WHEN u.lastLoginAt IS NULL THEN 1 ELSE 0 END AS HIDDEN neverLogged')
                ->orderBy('neverLogged', 'ASC')->addOrderBy('u.lastLoginAt', $direction),
            UserSort::Exams => $qb->orderBy('exams', $direction),
        };
        $qb->addOrderBy('u.id', 'ASC')
            ->setFirstResult(($page - 1) * self::PER_PAGE)
            ->setMaxResults(self::PER_PAGE);

        $rows = [];
        /** @var list<array{0: User, exams: int|string}> $results */
        $results = $qb->getQuery()->getResult();
        foreach ($results as $result) {
            $rows[] = new UserRow($result[0], (int) $result['exams']);
        }

        $count = $this->entityManager->createQueryBuilder()->select('COUNT(u.id)')->from(User::class, 'u');
        $this->applyCriteria($count, $query, $filter, $now);

        return ['rows' => $rows, 'total' => (int) $count->getQuery()->getSingleScalarResult()];
    }

    /** Nombre d'épreuves d'un compte. */
    public function examCount(User $user): int
    {
        return (int) $this->entityManager->createQuery('SELECT COUNT(e.id) FROM App\Entity\Exam e WHERE e.owner = :user')
            ->setParameter('user', $user)
            ->getSingleScalarResult();
    }

    /** Nombre de comptes ayant encore le rôle super-admin. */
    public function superAdminCount(): int
    {
        // Les rôles sont une liste JSON : on cherche le rôle entre guillemets dans son texte
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM app_user WHERE CAST(roles AS TEXT) LIKE :role',
            ['role' => '%"'.User::ROLE_SUPER_ADMIN.'"%'],
        );
    }

    private function applyCriteria(QueryBuilder $qb, string $query, UserFilter $filter, \DateTimeImmutable $now): void
    {
        $query = trim($query);
        if ('' !== $query) {
            $qb->andWhere('LOWER(u.email) LIKE :q OR LOWER(u.displayName) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($query), '%_\\').'%');
        }
        $since = $now->modify(\sprintf('-%d days', UserFilter::ACTIVE_DAYS));
        match ($filter) {
            UserFilter::All => null,
            UserFilter::Active => $qb->andWhere('u.lastLoginAt >= :since')->setParameter('since', $since),
            UserFilter::Inactive => $qb->andWhere('u.lastLoginAt IS NULL OR u.lastLoginAt < :since')->setParameter('since', $since),
            UserFilter::Unverified => $qb->andWhere('u.emailVerifiedAt IS NULL'),
            UserFilter::Suspended => $qb->andWhere('u.suspendedAt IS NOT NULL'),
            UserFilter::FullAccess => $qb->andWhere('EXISTS (SELECT g.id FROM App\Entity\AccessGrant g WHERE g.user = u AND g.revokedAt IS NULL AND (g.expiresOn IS NULL OR g.expiresOn >= :today))')
                ->setParameter('today', AccessGrant::today($now)->format('Y-m-d')),
        };
    }
}
