<?php

declare(strict_types=1);

namespace App\Account\Plan;

/**
 * Offre d'un compte et ce qui la donne.
 */
final readonly class AccountPlan
{
    public function __construct(
        public Plan $plan,
        /** Ce qui donne l'offre, en quelques mots : « Accès complet offert », « Abonnement personnel »… */
        public ?string $source = null,
        /** Dernier jour inclus, null : sans fin (ou offre gratuite). */
        public ?\DateTimeImmutable $until = null,
    ) {
    }

    public static function free(): self
    {
        return new self(Plan::Free);
    }

    public function isFull(): bool
    {
        return Plan::Full === $this->plan;
    }
}
