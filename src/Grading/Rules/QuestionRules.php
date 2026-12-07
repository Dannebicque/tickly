<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Ce qu'il faut savoir d'une question pour calculer ses points.
 */
final readonly class QuestionRules
{
    /**
     * @param list<bool>   $correct     réponses justes, dans l'ordre du sujet
     * @param list<string> $levels      barèmes du plus général au plus précis (règle simple, épreuve, section, question) ; vides tolérés
     * @param list<string> $answerRules barème de chaque réponse ('' si aucun) : même longueur que $correct, ou vide
     */
    public function __construct(
        public bool $multiple,
        public array $correct,
        public array $levels = [],
        public array $answerRules = [],
        public float $points = 2.0,
    ) {
    }
}
