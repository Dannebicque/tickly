<?php

declare(strict_types=1);

namespace App\Entity;

use App\Admin\AdminAction;
use App\Repository\AdminAuditEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne du journal d'audit de l'administration : qui a fait quoi, sur quel compte, quand.
 * Jamais modifiée. Les adresses sont copiées pour rester lisibles après la suppression d'un compte.
 */
#[ORM\Entity(repositoryClass: AdminAuditEntryRepository::class)]
#[ORM\Index(name: 'admin_audit_occurred_at', columns: ['occurred_at'])]
class AdminAuditEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $occurredAt;

    /**
     * @param array<string, string> $details motif, etc. Jamais de contenu d'épreuve ni de donnée d'élève.
     */
    public function __construct(
        /** Null : action lancée en console, ou compte de l'auteur supprimé depuis. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $actor,
        #[ORM\Column(length: 180)]
        private string $actorLabel,
        #[ORM\Column(length: 30, enumType: AdminAction::class)]
        private AdminAction $action,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $target,
        #[ORM\Column(length: 180)]
        private string $targetEmail,
        #[ORM\Column(type: Types::JSON)]
        private array $details = [],
        ?\DateTimeImmutable $occurredAt = null,
    ) {
        $this->occurredAt = $occurredAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getActorLabel(): string
    {
        return $this->actorLabel;
    }

    public function getAction(): AdminAction
    {
        return $this->action;
    }

    public function getTarget(): ?User
    {
        return $this->target;
    }

    public function getTargetEmail(): string
    {
        return $this->targetEmail;
    }

    /** @return array<string, string> */
    public function getDetails(): array
    {
        return $this->details;
    }
}
