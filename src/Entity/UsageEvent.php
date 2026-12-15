<?php

declare(strict_types=1);

namespace App\Entity;

use App\Usage\UsageKind;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne du journal d'usage : un type, un nombre, une date, le compte.
 *
 * Ni titre, ni identifiant d'épreuve, ni élève. Le compte est oublié à sa suppression,
 * et après USAGE_RETENTION_MONTHS mois (App\Usage\UsageRetention) : seuls les totaux restent.
 */
#[ORM\Entity]
#[ORM\Index(name: 'usage_event_occurred_at', columns: ['occurred_at'])]
class UsageEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $occurredAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $user,
        #[ORM\Column(length: 30, enumType: UsageKind::class)]
        private UsageKind $kind,
        #[ORM\Column]
        private int $quantity = 1,
        ?\DateTimeImmutable $occurredAt = null,
    ) {
        $this->occurredAt = $occurredAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getKind(): UsageKind
    {
        return $this->kind;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
