<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading;

use App\Entity\Answer;
use App\Entity\Question;
use App\Entity\Scoring;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Grading\Grader;
use PHPUnit\Framework\TestCase;

/**
 * Le calcul par le barème détaillé (App\Grading\Rules) donne exactement les notes d'avant (LegacyGrader) pour les règles de l'écran,
 * sur toutes les façons de cocher des questions de 1 à 5 réponses.
 */
final class RulesRegressionTest extends TestCase
{
    public function testSameScoresAsBefore(): void
    {
        mt_srand(20261207);
        $compared = 0;
        foreach ([QuestionType::Single, QuestionType::Multiple] as $type) {
            foreach (MultipleChoiceRule::cases() as $rule) {
                foreach ([0.0, 0.25, 0.5] as $penalty) {
                    $scoring = new Scoring();
                    $scoring->multipleRule = $rule;
                    $scoring->singleWrongPenalty = $penalty;
                    foreach ([1.0, 2.0, 1.5, 3.0] as $points) {
                        for ($n = 1; $n <= 5; ++$n) {
                            for ($key = 0; $key < 2 ** $n; ++$key) {
                                $correct = array_map(static fn (int $i): bool => (bool) ($key >> $i & 1), range(0, $n - 1));
                                if (QuestionType::Single === $type && 1 !== array_sum($correct)) {
                                    continue;
                                }
                                $question = new Question($type, 'Énoncé', $points);
                                foreach ($correct as $i => $isCorrect) {
                                    $question->addAnswer(new Answer('R'.$i, $isCorrect));
                                }
                                $order = range(0, $n - 1);
                                shuffle($order);
                                for ($ticks = 0; $ticks < 2 ** $n; ++$ticks) {
                                    $checked = array_values(array_filter(range(0, $n - 1), static fn (int $i): bool => (bool) ($ticks >> $i & 1)));
                                    foreach ([false, true] as $doubtful) {
                                        $legacy = LegacyGrader::score($question, $order, $checked, [], $doubtful, $scoring);
                                        $now = Grader::score($question, $order, $checked, [], $doubtful, $scoring);
                                        $context = \sprintf('%s %s pénalité %s, %s pts, justes %s, cochées %s', $type->name, $rule->name, $penalty, $points, json_encode($correct), json_encode($checked));
                                        self::assertEqualsWithDelta($legacy->points, $now->points, 1e-9, $context);
                                        self::assertSame($legacy->issue, $now->issue, $context);
                                        ++$compared;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        self::assertGreaterThan(10000, $compared);
    }
}
