<?php

declare(strict_types=1);

namespace App\Grading;

/**
 * Points d'un élève à une question, et ce qui mérite un coup d'œil de l'enseignant.
 */
final readonly class QuestionScore
{
    /** Aucune case cochée. */
    public const string BLANK = 'blank';
    /** Réponses contradictoires : plusieurs cases à une question à réponse unique, case douteuse non tranchée. */
    public const string AMBIGUOUS = 'ambiguous';
    /** Question rédigée sans note cochée par l'enseignant. */
    public const string UNGRADED = 'ungraded';
    /** Barème impossible à calculer pour cette copie (division par zéro…) : 0 en attendant une correction. */
    public const string SCORING_ERROR = 'scoring-error';
    /** Question retirée des notes par l'enseignant. */
    public const string EXCLUDED = 'excluded';
    /** Question donnée juste à tous par l'enseignant. */
    public const string GRANTED = 'granted';

    public function __construct(
        public float $points,
        public ?string $issue = null,
        /** Aucune case cochée (réglage vide) : la question peut être retirée du calcul de la note finale. */
        public bool $empty = false,
    ) {
    }
}
