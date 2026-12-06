<?php

declare(strict_types=1);

namespace App\Roster;

/**
 * Rôle d'une colonne d'un fichier d'élèves.
 */
enum RosterColumn: string
{
    case Number = 'number';
    case LastName = 'lastName';
    case FirstName = 'firstName';
    /** Nom et prénom dans la même colonne, comme « DUPONT Marie » dans Pronote. */
    case FullName = 'fullName';

    public function label(): string
    {
        return match ($this) {
            self::Number => 'Numéro',
            self::LastName => 'Nom',
            self::FirstName => 'Prénom',
            self::FullName => 'Nom et prénom',
        };
    }
}
