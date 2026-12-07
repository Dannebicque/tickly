<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading;

use App\Entity\Question;
use App\Entity\Scoring;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Grading\QuestionScore;

/**
 * Copie figée du calcul d'avant le barème AMC, gardée pour les tests de non-régression.
 *
 * Barème d'une question, d'après la logique d'Auto Multiple Choice (règles affichées sur la copie) :
 *
 * - réponse unique : tous les points si la bonne case est la seule cochée ; une case fausse retire la pénalité
 *   choisie (0, 0,25 ou 0,5 point) ; aucune case ou plusieurs cases : 0 ;
 * - plusieurs réponses : tout ou rien, au prorata des cases justes (cochées ou laissées vides à raison),
 *   ou un point retiré par case fausse, sans descendre sous 0 ; aucune case cochée : 0, sauf si la question
 *   n'a pas de bonne réponse ;
 * - question rédigée : la note cochée par l'enseignant dans la zone qui lui est réservée.
 */
final class LegacyGrader
{
    /**
     * @param list<int>   $order   position d'origine de chaque réponse affichée sur la copie
     * @param list<int>   $checked réponses cochées, par position affichée
     * @param list<float> $grades  notes cochées par l'enseignant (question rédigée)
     */
    public static function score(Question $question, array $order, array $checked, array $grades, bool $doubtful, Scoring $scoring): QuestionScore
    {
        $points = $question->getPoints();
        if (QuestionType::Open === $question->getType()) {
            if ([] === $grades) {
                return new QuestionScore(0.0, QuestionScore::UNGRADED);
            }

            // Deux notes cochées : la plus haute, signalée
            return new QuestionScore(min($points, max($grades)), \count($grades) > 1 || $doubtful ? QuestionScore::AMBIGUOUS : null);
        }

        $answers = $question->getAnswers()->getValues();
        $correct = [];
        foreach ($order as $shown => $original) {
            $correct[$shown] = isset($answers[$original]) && $answers[$original]->isCorrect();
        }
        $checked = array_values(array_unique(array_filter($checked, static fn (int $a): bool => isset($correct[$a]))));
        $issue = $doubtful ? QuestionScore::AMBIGUOUS : null;

        if (QuestionType::Single === $question->getType()) {
            if ([] === $checked) {
                return new QuestionScore(0.0, $issue ?? QuestionScore::BLANK);
            }
            if (\count($checked) > 1) {
                return new QuestionScore(0.0, QuestionScore::AMBIGUOUS);
            }

            return new QuestionScore($correct[$checked[0]] ? $points : 0.0 - $scoring->singleWrongPenalty, $issue);
        }

        // Aucune case cochée alors qu'il y avait une bonne réponse : 0, pour ne pas gagner de points sans répondre
        if ([] === $checked && \in_array(true, $correct, true)) {
            return new QuestionScore(0.0, $issue ?? QuestionScore::BLANK);
        }

        $wrong = 0;
        foreach ($correct as $shown => $isCorrect) {
            if ($isCorrect !== \in_array($shown, $checked, true)) {
                ++$wrong;
            }
        }
        $boxes = max(1, \count($correct));
        $score = match ($scoring->multipleRule) {
            MultipleChoiceRule::AllOrNothing => 0 === $wrong ? $points : 0.0,
            MultipleChoiceRule::Proportional => $points * ($boxes - $wrong) / $boxes,
            MultipleChoiceRule::PenaltyPerWrongBox => max(0.0, $points - $wrong),
        };

        return new QuestionScore(round($score, 4), $issue);
    }
}
