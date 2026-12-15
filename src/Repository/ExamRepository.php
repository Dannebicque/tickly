<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exam;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Exam>
 */
final class ExamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Exam::class);
    }

    /** @return list<Exam> les épreuves d'un enseignant, les plus récentes d'abord */
    public function findByOwner(User $owner): array
    {
        /* @var list<Exam> */
        return $this->createQueryBuilder('e')
            ->where('e.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('e.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByOwnerAndSlug(User $owner, string $slug): ?Exam
    {
        return $this->findOneBy(['owner' => $owner, 'slug' => $slug]);
    }

    public function slugExists(User $owner, string $slug): bool
    {
        return null !== $this->findOneByOwnerAndSlug($owner, $slug);
    }

    /** L'épreuve est-elle encore en base ? Lu en base, sans la mémoire de Doctrine (suppression par une autre requête). */
    public function stillExists(Exam $exam): bool
    {
        return null !== $exam->getId() && 0 < (int) $this->getEntityManager()
            ->createQuery(\sprintf('SELECT COUNT(e.id) FROM %s e WHERE e.id = :id', Exam::class))
            ->setParameter('id', $exam->getId())
            ->getSingleScalarResult();
    }
}
