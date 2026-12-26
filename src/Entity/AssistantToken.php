<?php

declare(strict_types=1);

namespace App\Entity;

use App\Assistant\TokenKind;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un jeton remis à un assistant : court, pour lire et proposer, ou long, pour obtenir le suivant.
 * La base ne garde que son empreinte.
 */
#[ORM\Entity]
class AssistantToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Jeton de renouvellement déjà échangé contre un nouveau : le revoir plus tard trahit une copie. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $renewedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AssistantAccess $access,
        #[ORM\Column(length: 10, enumType: TokenKind::class)]
        private TokenKind $kind,
        /** Empreinte SHA-256, jamais le jeton lui-même. */
        #[ORM\Column(length: 64, unique: true)]
        private string $hash,
        #[ORM\Column]
        private \DateTimeImmutable $expiresAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccess(): AssistantAccess
    {
        return $this->access;
    }

    public function getKind(): TokenKind
    {
        return $this->kind;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function getRenewedAt(): ?\DateTimeImmutable
    {
        return $this->renewedAt;
    }

    public function markRenewed(\DateTimeImmutable $at): void
    {
        $this->renewedAt ??= $at;
    }
}
