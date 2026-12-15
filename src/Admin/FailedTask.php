<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Une tâche de fond en échec, telle que l'administration l'affiche : un type en mots, une date, l'erreur.
 */
final readonly class FailedTask
{
    public function __construct(
        public string $id,
        public string $label,
        public ?\DateTimeInterface $failedAt,
        public string $error,
    ) {
    }
}
