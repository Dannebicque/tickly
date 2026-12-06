<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StudentList;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StudentList>
 */
final class StudentListRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StudentList::class);
    }

    /** Les listes de l'enseignant, par nom ; pour les choix d'un formulaire. */
    public function ownedBy(User $owner): QueryBuilder
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('l.name', 'ASC')
            ->addOrderBy('l.id', 'ASC');
    }

    /** @return list<array{list: StudentList, count: int}> les listes de l'enseignant avec leur nombre d'élèves */
    public function summaries(User $owner): array
    {
        /** @var list<array{list_entity: StudentList, count: int|string}> $rows */
        $rows = $this->ownedBy($owner)
            ->select('l AS list_entity', 'COUNT(s.id) AS count')
            ->leftJoin('l.students', 's')
            ->groupBy('l.id')
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): array => ['list' => $row['list_entity'], 'count' => (int) $row['count']], $rows);
    }
}
