<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\AdminAuditEntry;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Inscrit les actions d'administration au journal d'audit. Enregistre avec le reste au prochain flush.
 */
final readonly class AdminAudit
{
    public const string CONSOLE = 'Console';

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param User|null             $actor   null pour une commande console
     * @param User|null             $target  null pour une action sans compte (tâche de fond)
     * @param array<string, string> $details
     */
    public function record(?User $actor, AdminAction $action, ?User $target, array $details = []): AdminAuditEntry
    {
        $entry = new AdminAuditEntry($actor, $actor?->getEmail() ?? self::CONSOLE, $action, $target, $target?->getEmail() ?? '', $details);
        $this->entityManager->persist($entry);

        return $entry;
    }
}
