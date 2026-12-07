<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Answer;
use App\Entity\Question;
use App\Entity\Scoring;
use App\Entity\Section;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Grading\Rules\QuestionRules;

/**
 * Niveaux de barème d'une question, du plus général au plus précis (docs/specs/bareme.md, § 3).
 *
 * Les règles simples de l'écran « Mise en page et barème » sont traduites en barème (§ 3.2) :
 *
 * - réponse unique : juste=points, faux=-pénalité ;
 * - plusieurs réponses, tout ou rien : toutourien=points ;
 * - plusieurs réponses, au prorata des cases bien traitées : juste=points/CASES, faux=0 ;
 * - plusieurs réponses, un point retiré par case fausse : retrait=points ;
 * - plusieurs réponses sans réponse juste : en plus, vide=points (ne rien cocher est juste).
 */
final class ScoringStrategies
{
    /**
     * Règle de l'épreuve, barème détaillé de l'épreuve, de la section, puis de la question ;
     * chaque réponse peut avoir le sien.
     */
    public static function question(Question $question, Scoring $scoring, ?Section $section = null): QuestionRules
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

        return new QuestionRules(
            $multiple,
            $correct,
            array_values(array_filter($levels, static fn (?string $level): bool => null !== $level && '' !== trim($level))),
            array_map(static fn (Answer $a): string => $a->getScoring(), $answers),
            $question->getPoints(),
        );
    }

    /** Barème équivalent à la règle simple de l'épreuve pour une question de ces points. */
    public static function preset(float $points, bool $multiple, bool $hasCorrect, Scoring $scoring): string
    {
        $p = self::number($points);
        if (!$multiple) {
            return 'juste='.$p.', faux='.self::number(-$scoring->singleWrongPenalty);
        }
        $preset = match ($scoring->multipleRule) {
            MultipleChoiceRule::AllOrNothing => 'toutourien='.$p,
            MultipleChoiceRule::Proportional => 'juste='.$p.'/CASES, faux=0',
            MultipleChoiceRule::PenaltyPerWrongBox => 'retrait='.$p,
        };

        return $hasCorrect ? $preset : $preset.', vide='.$p;
    }

    public static function number(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }
}
