<?php

declare(strict_types=1);

namespace App\Identification;

/**
 * Motif d'absence d'un élève sans copie, repris dans l'export des notes.
 */
enum AbsenceReason: string
{
    case Absent = 'absent';
    case Excused = 'excused';

    public function label(): string
    {
        return match ($this) {
            self::Absent => 'Absent',
            self::Excused => 'Absent justifié',
        };
    }
}
