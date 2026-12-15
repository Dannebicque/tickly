<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un enseignant qui a un compte Tickly.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity(fields: ['email'], message: 'Un compte existe déjà avec cette adresse e-mail.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** Administration de l'instance : inscrits, suspensions. Donné seulement en console (app:admin:promouvoir). */
    public const string ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: 'Indiquez votre adresse e-mail.')]
    #[Assert\Email(message: "Cette adresse e-mail n'est pas valide. Exemple : prenom.nom@exemple.fr.")]
    #[Assert\Length(max: 180, maxMessage: "L'adresse e-mail ne doit pas dépasser {{ limit }} caractères.")]
    private string $email = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Indiquez votre nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private string $displayName = '';

    /** Empreinte du mot de passe (jamais le mot de passe lui-même). */
    #[ORM\Column]
    private string $password = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Adresse confirmée par le lien envoyé à l'inscription. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    /** Empreinte SHA-256 du lien de nouveau mot de passe envoyé par e-mail (jamais le lien lui-même). */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $passwordResetHash = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $passwordResetExpiresAt = null;

    /** Dernière connexion réussie (formulaire ou « Rester connecté »). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    /** Compte suspendu par un super-admin : la connexion est refusée. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $suspendedAt = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $suspensionReason = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): static
    {
        $this->displayName = trim($displayName);

        return $this;
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function markEmailVerified(\DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->emailVerifiedAt ??= $at;
    }

    public function isSuperAdmin(): bool
    {
        return \in_array(self::ROLE_SUPER_ADMIN, $this->roles, true);
    }

    public function grantSuperAdmin(): void
    {
        if (!$this->isSuperAdmin()) {
            $this->roles[] = self::ROLE_SUPER_ADMIN;
        }
    }

    public function revokeSuperAdmin(): void
    {
        $this->roles = array_values(array_filter($this->roles, static fn (string $role): bool => self::ROLE_SUPER_ADMIN !== $role));
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function recordLogin(\DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->lastLoginAt = $at;
    }

    public function isSuspended(): bool
    {
        return null !== $this->suspendedAt;
    }

    public function getSuspendedAt(): ?\DateTimeImmutable
    {
        return $this->suspendedAt;
    }

    public function getSuspensionReason(): ?string
    {
        return $this->suspensionReason;
    }

    public function suspend(string $reason, \DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->suspendedAt = $at;
        $this->suspensionReason = trim($reason);
    }

    public function reinstate(): void
    {
        $this->suspendedAt = null;
        $this->suspensionReason = null;
    }

    public function getPasswordResetExpiresAt(): ?\DateTimeImmutable
    {
        return $this->passwordResetExpiresAt;
    }

    /** Le lien reçu correspond-il à la dernière demande, encore valable ? */
    public function acceptsPasswordReset(string $hash, \DateTimeImmutable $now): bool
    {
        return null !== $this->passwordResetHash && hash_equals($this->passwordResetHash, $hash)
            && null !== $this->passwordResetExpiresAt && $this->passwordResetExpiresAt > $now;
    }

    public function requestPasswordReset(string $hash, \DateTimeImmutable $expiresAt): void
    {
        $this->passwordResetHash = $hash;
        $this->passwordResetExpiresAt = $expiresAt;
    }

    /** Nouveau mot de passe enregistré : le lien envoyé ne sert plus. */
    public function changePassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
        $this->passwordResetHash = null;
        $this->passwordResetExpiresAt = null;
    }

    /**
     * Ne garde en session qu'un condensé de l'empreinte (recommandation Symfony 7.3+).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
