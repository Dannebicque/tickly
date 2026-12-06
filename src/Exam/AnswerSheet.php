<?php

declare(strict_types=1);

namespace App\Exam;

/** Où l'élève coche ses réponses. */
enum AnswerSheet: string
{
    /** Feuille réponse séparée : le sujet se réutilise, la lecture est plus robuste. */
    case Separate = 'separate';
    /** Cases à côté de chaque question, dans le sujet. */
    case Inline = 'inline';

    public function label(): string
    {
        return match ($this) {
            self::Separate => 'Séparée',
            self::Inline => 'Réponses dans le sujet',
        };
    }
}
