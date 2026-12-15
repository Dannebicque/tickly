<?php

declare(strict_types=1);

namespace App\Usage;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Après 24 mois, le journal d'usage oublie le compte : seuls les totaux restent.
 */
final readonly class UsageRetention
{
    public const int MONTHS = 24;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @return int lignes rendues anonymes */
    public function anonymize(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        return (int) $this->entityManager->createQuery('UPDATE App\Entity\UsageEvent e SET e.user = NULL WHERE e.user IS NOT NULL AND e.occurredAt < :before')
            ->setParameter('before', $now->modify(\sprintf('-%d months', self::MONTHS)))
            ->execute();
    }
}
