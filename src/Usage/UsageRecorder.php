<?php

declare(strict_types=1);

namespace App\Usage;

use App\Entity\UsageEvent;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Note un usage pour le tableau de bord de l'administration : un type et un nombre, rien d'autre.
 */
final readonly class UsageRecorder
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function record(User $user, UsageKind $kind, int $quantity = 1): void
    {
        if ($quantity <= 0) {
            return;
        }
        $this->entityManager->persist(new UsageEvent($user, $kind, $quantity));
        $this->entityManager->flush();
    }
}
