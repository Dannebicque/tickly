<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccessGrantRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Accès complet offert à un compte par un super-admin, sans abonnement (par exemple un collègue).
 *
 * Valable du jour de l'octroi jusqu'au jour d'échéance inclus, ou sans fin. Un retrait
 * le termine plus tôt. Les octrois passés restent, pour l'historique de la fiche.
 */
#[ORM\Entity(repositoryClass: AccessGrantRepository::class)]
class AccessGrant
{
    /** Les jours d'échéance s'entendent à l'heure française. */
    public const string TIMEZONE = 'Europe/Paris';

    public const int REASON_MAX_LENGTH = 200;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $grantedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $revokedByLabel = null;

    #[ORM\Column(length: self::REASON_MAX_LENGTH, nullable: true)]
    private ?string $revokeReason = null;

    /** Rappel d'échéance envoyé (une seule fois). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reminderSentAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 180)]
        private string $grantedByLabel,
        #[ORM\Column(length: self::REASON_MAX_LENGTH)]
        private string $reason,
        /** Dernier jour d'accès, inclus. Null : sans fin. */
        #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $expiresOn = null,
        /** La personne est prévenue par e-mail : à l'octroi et avant l'échéance. */
        #[ORM\Column(options: ['default' => true])]
        private bool $notify = true,
        ?\DateTimeImmutable $grantedAt = null,
    ) {
        $this->reason = trim($reason);
        $this->grantedAt = $grantedAt ?? new \DateTimeImmutable();
    }

    /** Le jour courant à l'heure française. */
    public static function today(\DateTimeImmutable $now = new \DateTimeImmutable()): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone(self::TIMEZONE))->setTime(0, 0);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getGrantedByLabel(): string
    {
        return $this->grantedByLabel;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getGrantedAt(): \DateTimeImmutable
    {
        return $this->grantedAt;
    }

    public function getExpiresOn(): ?\DateTimeImmutable
    {
        return $this->expiresOn;
    }

    public function isNotified(): bool
    {
        return $this->notify;
    }

    public function getReminderSentAt(): ?\DateTimeImmutable
    {
        return $this->reminderSentAt;
    }

    public function markReminderSent(\DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->reminderSentAt ??= $at;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getRevokedByLabel(): ?string
    {
        return $this->revokedByLabel;
    }

    public function getRevokeReason(): ?string
    {
        return $this->revokeReason;
    }

    public function isActive(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return null === $this->revokedAt
            && (null === $this->expiresOn || $this->expiresOn->format('Y-m-d') >= self::today($now)->format('Y-m-d'));
    }

    public function isExpired(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return null === $this->revokedAt && !$this->isActive($now);
    }

    public function revoke(string $byLabel, string $reason, \DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->revokedAt ??= $at;
        $this->revokedByLabel ??= $byLabel;
        $this->revokeReason ??= trim($reason);
    }
}
