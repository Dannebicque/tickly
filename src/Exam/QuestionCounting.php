<?php

declare(strict_types=1);

namespace App\Exam;

/**
 * Place d'une question dans les notes, choisie après la correction : une question ratée ou ambiguë
 * peut être retirée du calcul, ou donnée juste à tous. La copie imprimée ne change pas.
 */
enum QuestionCounting: string
{
    case Counted = 'counted';
    /** Ni dans les points de l'élève, ni dans le total du sujet. */
    case Excluded = 'excluded';
    /** Tous les élèves présents reçoivent le maximum de la question. */
    case Granted = 'granted';

    public function label(): string
    {
        return match ($this) {
            self::Counted => 'Compte normalement',
            self::Excluded => 'Ne compte pas',
            self::Granted => 'Tous les points à tous',
        };
    }
}
