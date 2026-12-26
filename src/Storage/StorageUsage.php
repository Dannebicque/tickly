<?php

declare(strict_types=1);

namespace App\Storage;

/**
 * Place occupée par un compte, en octets, et son plafond.
 */
final readonly class StorageUsage
{
    /** À partir de ce taux, l'enseignant est prévenu avant d'être bloqué. */
    public const int WARNING_PERCENT = 80;

    public function __construct(
        public int $used,
        /** Null : pas de plafond. */
        public ?int $limit,
    ) {
    }

    /** De 0 à 100, arrondi vers le bas : 100 seulement quand l'espace est plein. */
    public function percent(): int
    {
        return null === $this->limit ? 0 : min(100, intdiv(100 * $this->used, $this->limit));
    }

    public function isNearlyFull(): bool
    {
        return $this->percent() >= self::WARNING_PERCENT;
    }

    public function isFull(): bool
    {
        return null !== $this->limit && $this->used >= $this->limit;
    }

    /** Ces octets de plus tiennent-ils ? Sans octet annoncé : reste-t-il de la place ? */
    public function accepts(int $incoming): bool
    {
        return null === $this->limit || (!$this->isFull() && $this->used + $incoming <= $this->limit);
    }
}
