<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Question;
use App\Entity\Scoring;
use App\Exam\QuestionType;
use App\Grading\Rules\Outcome;
use App\Grading\Rules\QuestionRules;
use App\Grading\Rules\QuestionScorer;
use App\Grading\Rules\RuleException;

/**
 * Points d'une question : barème détaillé de Tickly (App\Grading\Rules, docs/specs/bareme.md), niveaux
 * réunis par ScoringStrategies. Avec les règles proposées à l'écran :
 *
 * - réponse unique : tous les points si la bonne case est la seule cochée ; une case fausse retire la pénalité
 *   choisie (0, 0,25 ou 0,5 point) ; aucune case ou plusieurs cases : 0 ;
 * - plusieurs réponses : tout ou rien, au prorata des cases justes (cochées ou laissées vides à raison),
 *   ou un point retiré par case fausse, sans descendre sous 0 ; aucune case cochée : 0, sauf si la question
 *   n'a pas de bonne réponse ;
 * - question rédigée : la note cochée par l'enseignant dans la zone qui lui est réservée.
 */
final class Grader
{
    /**
     * @param list<int>   $order   position d'origine de chaque réponse affichée sur la copie
     * @param list<int>   $checked réponses cochées, par position affichée
     * @param list<float> $grades  notes cochées par l'enseignant (question rédigée)
     */
    public static function score(Question $question, array $order, array $checked, array $grades, bool $doubtful, Scoring|QuestionRules $scoring): QuestionScore
    {
        $points = $question->getPoints();
        if (QuestionType::Open === $question->getType()) {
            if ([] === $grades) {
                return new QuestionScore(0.0, QuestionScore::UNGRADED, true);
            }

            // Deux notes cochées : la plus haute, signalée
            return new QuestionScore(min($points, max($grades)), \count($grades) > 1 || $doubtful ? QuestionScore::AMBIGUOUS : null);
        }

        $rules = $scoring instanceof QuestionRules ? $scoring : ScoringStrategies::question($question, $scoring);
        $ticked = [];
        foreach ($checked as $shown) {
            if (isset($order[$shown], $rules->correct[$order[$shown]])) {
                $ticked[] = $order[$shown];
            }
        }
        $issue = $doubtful ? QuestionScore::AMBIGUOUS : null;

        try {
            $result = (new QuestionScorer())->score($rules, $ticked);
        } catch (RuleException) {
            return new QuestionScore(0.0, QuestionScore::SCORING_ERROR);
        }

        $issue = match ($result->reason) {
            Outcome::ERROR => QuestionScore::SCORING_ERROR,
            Outcome::INCOHERENT => QuestionScore::AMBIGUOUS,
            // Ne rien cocher n'est un oubli que s'il y avait une bonne réponse à cocher
            Outcome::BLANK => $issue ?? (\in_array(true, $rules->correct, true) ? QuestionScore::BLANK : null),
            default => $issue,
        };

        return new QuestionScore(round($result->points, 4) + 0.0, $issue, Outcome::BLANK === $result->reason);
    }
}
