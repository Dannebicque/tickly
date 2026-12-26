<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exam;
use App\Entity\QuestionProposal;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<QuestionProposal>
 */
final class QuestionProposalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuestionProposal::class);
    }

    /** @return list<QuestionProposal> à relire pour cette épreuve, dans l'ordre d'arrivée */
    public function ofExam(Exam $exam): array
    {
        return $this->findBy(['exam' => $exam], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<QuestionProposal> à relire, toutes épreuves confondues, dans l'ordre d'arrivée */
    public function ofOwner(User $owner): array
    {
        /* @var list<QuestionProposal> */
        return $this->createQueryBuilder('p')
            ->join('p.exam', 'e')->addSelect('e')
            ->where('e.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countOfOwner(User $owner): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->join('p.exam', 'e')
            ->where('e.owner = :owner')
            ->setParameter('owner', $owner)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
