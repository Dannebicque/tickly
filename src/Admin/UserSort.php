<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Colonnes de tri de la liste des inscrits.
 */
enum UserSort: string
{
    case Name = 'nom';
    case Email = 'email';
    case CreatedAt = 'inscription';
    case LastLogin = 'connexion';
    case Exams = 'epreuves';

    /** Sens par défaut au premier clic : les dates et les nombres du plus grand au plus petit. */
    public function defaultDescending(): bool
    {
        return \in_array($this, [self::CreatedAt, self::LastLogin, self::Exams], true);
    }
}
