<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un assistant IA (Claude, ChatGPT, Le Chat…) qui s'est présenté à cette instance pour demander un accès
 * (enregistrement dynamique OAuth, RFC 7591). Son nom est celui qu'il déclare : il ne prouve rien.
 */
#[ORM\Entity]
class AssistantClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Identifiant public (« client_id »), sans secret associé. */
    #[ORM\Column(length: 64, unique: true)]
    private string $identifier;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @param list<string> $redirectUris adresses de retour, les seules où un code d'accès est envoyé */
    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(type: Types::JSON)]
        private array $redirectUris,
    ) {
        $this->identifier = bin2hex(random_bytes(16));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function getRedirectUris(): array
    {
        return $this->redirectUris;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
