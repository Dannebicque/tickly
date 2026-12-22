<?php

declare(strict_types=1);

namespace App\Grading;

use App\Exam\QuestionCounting;
use App\Validator\ScoringRule;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ce qui fait les points d'une question sans changer la copie imprimée.
 */
final class QuestionAdjustment
{
    /**
     * @param list<int>    $correct       bonnes réponses, par position dans le sujet
     * @param list<string> $answerScoring barème propre à chaque réponse (réglé dans l'éditeur)
     */
    public function __construct(
        #[Assert\NotNull(message: 'Indiquez les points de la question.')]
        #[Assert\Range(notInRangeMessage: 'Les points doivent être compris entre {{ min }} et {{ max }}.', min: 0, max: 100)]
        public ?float $points,
        public QuestionCounting $counting,
        #[ScoringRule]
        #[Assert\Length(max: 500, maxMessage: 'Un barème compte au plus {{ limit }} caractères.')]
        public string $scoring,
        public array $correct,
        public array $answerScoring,
    ) {
    }

    /** @return array{points: float|null, counting: string, scoring: string, correct: list<int>, answerScoring: list<string>} */
    public function toArray(): array
    {
        // Le navigateur peut envoyer les bonnes réponses dans un autre ordre
        $correct = $this->correct;
        sort($correct);

        return [
            'points' => $this->points,
            'counting' => $this->counting->value,
            'scoring' => trim($this->scoring),
            'correct' => $correct,
            'answerScoring' => $this->answerScoring,
        ];
    }

    /** Bonne réponse d'une question à réponse unique (boutons radio). */
    public function getSingleCorrect(): ?int
    {
        return $this->correct[0] ?? null;
    }

    public function setSingleCorrect(?int $answer): void
    {
        $this->correct = null === $answer ? [] : [$answer];
    }
}
