<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Filtres de la liste des inscrits.
 */
enum UserFilter: string
{
    case All = 'tous';
    case Active = 'actifs';
    case Inactive = 'inactifs';
    case Unverified = 'non-confirmes';
    case Suspended = 'suspendus';
    case FullAccess = 'acces-offert';

    /** Un compte est actif s'il s'est connecté depuis ce nombre de jours. */
    public const int ACTIVE_DAYS = 30;

    public function label(): string
    {
        return match ($this) {
            self::All => 'Tous',
            self::Active => 'Actifs (30 jours)',
            self::Inactive => 'Sans connexion depuis 30 jours',
            self::Unverified => 'Adresse non confirmée',
            self::Suspended => 'Suspendus',
            self::FullAccess => 'Accès complet offert',
        };
    }
}
