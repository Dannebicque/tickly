<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Answer;
use App\Entity\Question;
use App\Entity\Scoring;
use App\Entity\Section;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Grading\Amc\AmcQuestion;

/**
 * Traduit le barème de Tickly en réglages AMC, du plus général au plus précis.
 *
 * Les règles proposées à l'écran « Mise en page et barème » sont des barèmes AMC classiques,
 * calculés à partir des points de la question :
 *
 * - réponse unique : b=points, m=-pénalité ;
 * - plusieurs réponses, tout ou rien : mz=points ;
 * - plusieurs réponses, au prorata des cases justes : b=points/N, m=0 ;
 * - plusieurs réponses, un point retiré par case fausse : haut=points ;
 * - plusieurs réponses sans bonne réponse : v=points (ne rien cocher est juste).
 */
final class ScoringStrategies
{
    /**
     * Barèmes d'une question, du plus général au plus précis : règle de l'épreuve, barème AMC de l'épreuve,
     * de la section, puis de la question ; chaque réponse peut avoir le sien.
     */
    public static function question(Question $question, Scoring $scoring, ?Section $section = null): AmcQuestion
    {
        $answers = array_values($question->getAnswers()->toArray());
        $correct = array_map(static fn (Answer $a): bool => $a->isCorrect(), $answers);
        $multiple = QuestionType::Multiple === $question->getType();

        $levels = [
            self::preset($question->getPoints(), $multiple, \in_array(true, $correct, true), $scoring),
            $multiple ? $scoring->multipleStrategy : $scoring->singleStrategy,
            $multiple ? $section?->getScoringMultiple() : $section?->getScoringSingle(),
            $question->getScoring(),
        ];

        return new AmcQuestion(
            $multiple,
            $correct,
            array_map(static fn (Answer $a): string => $a->getScoring(), $answers),
            array_values(array_filter($levels, static fn (?string $level): bool => null !== $level && '' !== trim($level))),
        );
    }

    /** Barème AMC équivalent à la règle de l'épreuve pour une question de ces points. */
    public static function preset(float $points, bool $multiple, bool $hasCorrect, Scoring $scoring): string
    {
        $p = self::number($points);
        if (!$multiple) {
            return 'b='.$p.',m='.self::number(-$scoring->singleWrongPenalty);
        }
        $preset = match ($scoring->multipleRule) {
            MultipleChoiceRule::AllOrNothing => 'mz='.$p,
            MultipleChoiceRule::Proportional => 'b='.$p.'/N,m=0',
            MultipleChoiceRule::PenaltyPerWrongBox => 'haut='.$p,
        };

        return $hasCorrect ? $preset : $preset.',v='.$p;
    }

    public static function number(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }
}
