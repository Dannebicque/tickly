<?php

declare(strict_types=1);

namespace App\Exam;

/**
 * Barème des questions à plusieurs réponses, d'après la logique d'Auto Multiple Choice.
 */
enum MultipleChoiceRule: string
{
    /** Tous les points si toutes les cases sont justes, sinon 0. */
    case AllOrNothing = 'all-or-nothing';
    /** Points au prorata des cases justes (cochées à raison ou laissées vides à raison). */
    case Proportional = 'proportional';
    /** Un point retiré par case fausse, sans descendre sous 0. */
    case PenaltyPerWrongBox = 'penalty';

    public function label(): string
    {
        return match ($this) {
            self::AllOrNothing => 'Tout ou rien',
            self::Proportional => 'Proportionnel aux cases justes',
            self::PenaltyPerWrongBox => 'Points retirés par case fausse, plancher à 0',
        };
    }
}
