<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AssistantAccessRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * L'accès qu'un enseignant a donné à un assistant IA. Le supprimer coupe l'accès tout de suite :
 * ses jetons partent avec lui.
 *
 * Il naît avec un code à usage unique (« code d'autorisation » OAuth) ; il ne compte qu'une fois
 * ce code échangé par l'assistant (activatedAt).
 */
#[ORM\Entity(repositoryClass: AssistantAccessRepository::class)]
class AssistantAccess
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $activatedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AssistantClient $client,
        /** Empreinte SHA-256 du code, jamais le code lui-même. */
        #[ORM\Column(length: 64, unique: true)]
        private string $codeHash,
        #[ORM\Column]
        private \DateTimeImmutable $codeExpiresAt,
        #[ORM\Column(length: 2000)]
        private string $redirectUri,
        /** Défi PKCE (S256) : seul l'assistant qui a fait la demande peut échanger le code. */
        #[ORM\Column(length: 43)]
        private string $codeChallenge,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getClient(): AssistantClient
    {
        return $this->client;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isActive(): bool
    {
        return null !== $this->activatedAt;
    }

    public function activate(\DateTimeImmutable $at): void
    {
        $this->activatedAt = $at;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function markUsed(\DateTimeImmutable $at): void
    {
        $this->lastUsedAt = $at;
    }

    /** Le code peut-il être échangé avec cette adresse de retour et cette preuve PKCE ? */
    public function acceptsExchange(string $codeHash, string $redirectUri, string $verifier, \DateTimeImmutable $now): bool
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($this->codeHash, $codeHash)
            && $this->codeExpiresAt > $now
            && hash_equals($this->redirectUri, $redirectUri)
            && hash_equals($this->codeChallenge, $challenge);
    }
}
