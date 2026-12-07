<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Question;
use App\Entity\Scoring;
use App\Exam\QuestionType;
use App\Grading\Amc\AmcQuestion;
use App\Grading\Amc\AmcScore;
use App\Grading\Amc\AmcScorer;
use App\Grading\Amc\ScoringException;

/**
 * Points d'une question : le calcul des cases suit le barème d'Auto Multiple Choice (App\Grading\Amc\AmcScorer,
 * réglages traduits par ScoringStrategies). Avec les règles proposées à l'écran :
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
     * @param list<int>      $order   position d'origine de chaque réponse affichée sur la copie
     * @param list<int>      $checked réponses cochées, par position affichée
     * @param list<float>    $grades  notes cochées par l'enseignant (question rédigée)
     * @param AmcScorer|null $scorer  le même pour toute la copie (variables setglobal d'AMC)
     */
    public static function score(Question $question, array $order, array $checked, array $grades, bool $doubtful, Scoring|AmcQuestion $scoring, ?AmcScorer $scorer = null): QuestionScore
    {
        $points = $question->getPoints();
        if (QuestionType::Open === $question->getType()) {
            if ([] === $grades) {
                return new QuestionScore(0.0, QuestionScore::UNGRADED, true);
            }

            // Deux notes cochées : la plus haute, signalée
            return new QuestionScore(min($points, max($grades)), \count($grades) > 1 || $doubtful ? QuestionScore::AMBIGUOUS : null);
        }

        $amc = $scoring instanceof AmcQuestion ? $scoring : ScoringStrategies::question($question, $scoring);
        $ticked = array_fill(0, \count($amc->correct), false);
        foreach ($checked as $shown) {
            if (isset($order[$shown], $ticked[$order[$shown]])) {
                $ticked[$order[$shown]] = true;
            }
        }
        $issue = $doubtful ? QuestionScore::AMBIGUOUS : null;

        try {
            $result = ($scorer ?? new AmcScorer())->score($amc, $ticked);
        } catch (ScoringException) {
            return new QuestionScore(0.0, QuestionScore::SCORING_ERROR);
        }

        $issue = match ($result->why) {
            AmcScore::INCOHERENT => QuestionScore::AMBIGUOUS,
            // Ne rien cocher n'est un oubli que s'il y avait une bonne réponse à cocher
            AmcScore::BLANK => $issue ?? (\in_array(true, $amc->correct, true) ? QuestionScore::BLANK : null),
            default => $issue,
        };

        return new QuestionScore(round($result->points, 4) + 0.0, $issue, AmcScore::BLANK === $result->why);
    }
}
