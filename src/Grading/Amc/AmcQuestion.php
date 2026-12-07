<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Une question vue par le barème AMC : type, bonnes réponses et barèmes, dans l'ordre du sujet.
 */
final readonly class AmcQuestion
{
    /**
     * @param list<bool>   $correct          bonne réponse ou non, par réponse dans l'ordre du sujet
     * @param list<string> $answerStrategies barème propre à chaque réponse (« b=2 », « -1 »…), '' sinon
     * @param list<string> $strategies       barèmes de la question, du plus général au plus précis
     */
    public function __construct(
        public bool $multiple,
        public array $correct,
        public array $answerStrategies = [],
        public array $strategies = [],
    ) {
    }
}
