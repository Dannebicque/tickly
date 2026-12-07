<?php

declare(strict_types=1);

namespace App\Exam;

/** Arrondi de la note finale, avec les codes d'AMC (note_arrondi). */
enum MarkRounding: string
{
    case Nearest = 'n';
    case Down = 'i';
    case Up = 's';

    public function label(): string
    {
        return match ($this) {
            self::Nearest => 'Au plus proche',
            self::Down => 'Vers le bas',
            self::Up => 'Vers le haut',
        };
    }

    public function apply(float $value): float
    {
        // Petite marge : 13,999999 sur 0,25 de grain reste 14
        return match ($this) {
            self::Nearest => round($value),
            self::Down => floor($value + 1e-9),
            self::Up => ceil($value - 1e-9),
        };
    }
}
