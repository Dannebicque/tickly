<?php

declare(strict_types=1);

namespace App\Exam;

/** Arrondi de la note finale (docs/specs/bareme.md, § 10) : codes de App\Grading\Rules\FinalMark. */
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
}
