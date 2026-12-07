<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading;

use App\Exam\MarkRounding;
use App\Grading\ExamGrades;
use App\Grading\MarkRule;
use App\Grading\QuestionScore;
use PHPUnit\Framework\TestCase;

/**
 * Note finale comme AMC-note : note max, grain, arrondi, plafond, plancher, note nulle, SUF, allowempty.
 */
final class MarkRuleTest extends TestCase
{
    public function testRoundingFollowsTheStep(): void
    {
        // 7 points sur 12, note sur 20 : 11,666…
        self::assertSame(11.75, (new MarkRule(20, 0.25))->mark(7, 12));
        self::assertSame(11.5, (new MarkRule(20, 0.5, MarkRounding::Down))->mark(7, 12));
        self::assertSame(12.0, (new MarkRule(20, 1, MarkRounding::Up))->mark(7, 12));
        self::assertSame(11.67, (new MarkRule(20, 0.01))->mark(7, 12));
    }

    public function testWithoutMaximumTheMarkIsTheTotal(): void
    {
        self::assertSame(7.5, (new MarkRule(0, 0.5, MarkRounding::Down))->mark(7.8, 12));
        self::assertSame(12.0, (new MarkRule(0, 0.5))->scale(12));
    }

    public function testSufficientTotalCeilingAndFloor(): void
    {
        // SUF=10 : 12 points sur 12 donnent 24, plafonnés à 20 ; sans plafond, 24
        self::assertSame(20.0, (new MarkRule(20, 0.25, sufficient: 10))->mark(12, 12));
        self::assertSame(24.0, (new MarkRule(20, 0.25, ceiling: false, sufficient: 10))->mark(12, 12));
        // Total négatif : plancher à 0, ou -2,5 sans plancher
        self::assertSame(0.0, (new MarkRule(20, 0.25))->mark(-1.5, 12));
        self::assertSame(-2.5, (new MarkRule(20, 0.25, floor: null))->mark(-1.5, 12));
    }

    public function testNullMark(): void
    {
        // Note nulle 4 : 0 point donne 4, la moitié des points donne 12
        self::assertSame(4.0, (new MarkRule(20, 0.25, null: 4))->mark(0, 12));
        self::assertSame(12.0, (new MarkRule(20, 0.25, null: 4))->mark(6, 12));
    }

    public function testAllowEmptyCancelsTheBiggestBlankQuestions(): void
    {
        $scores = [new QuestionScore(2.0), new QuestionScore(0.0, QuestionScore::BLANK, true), new QuestionScore(-1.0, QuestionScore::BLANK, true), new QuestionScore(1.0)];
        $max = [2.0, 3.0, 1.0, 1.0];

        self::assertSame([2.0, 7.0], ExamGrades::total($scores, $max));
        // Une question sans réponse retirée : celle qui vaut le plus (3 points)
        self::assertSame([2.0, 4.0], ExamGrades::total($scores, $max, 1));
        self::assertSame([3.0, 3.0], ExamGrades::total($scores, $max, 5));
    }
}
