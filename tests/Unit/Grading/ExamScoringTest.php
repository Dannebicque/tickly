<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading;

use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\User;
use App\Exam\QuestionType;
use App\Exam\SubjectMapper;
use App\Grading\ExamScoring;
use App\Grading\Grader;
use PHPUnit\Framework\TestCase;

/**
 * Barèmes détaillés à quatre niveaux : épreuve, section, question, réponse.
 */
final class ExamScoringTest extends TestCase
{
    private static function exam(): Exam
    {
        $exam = new Exam(new User(), 'Barèmes');
        $exam->getScoring()->singleStrategy = 'faux=-1';
        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Q1', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false]]],
            ['k' => 'sec', 't' => 'Partie B', 'ss' => 'juste=2', 'sm' => 'toutourien=3'],
            ['k' => 'q', 'ty' => 'u', 'p' => 2, 'e' => 'Q2', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false, 's' => 'points=-3']]],
            ['k' => 'q', 'ty' => 'm', 'p' => 3, 'e' => 'Q3', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false]]],
            ['k' => 'q', 'ty' => 'm', 'p' => 3, 'e' => 'Q4', 's' => 'retrait=4', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false]]],
        ]);

        return $exam;
    }

    /** @param list<int> $checked */
    private static function points(Exam $exam, int $number, array $checked): float
    {
        $scoring = new ExamScoring($exam);
        $question = $exam->getQuestions()[$number - 1];

        return Grader::score($question, [0, 1], $checked, [], false, $scoring->question($question))->points;
    }

    public function testEachLevelRefinesThePreviousOne(): void
    {
        $exam = self::exam();

        // Épreuve : faux=-1 en plus de la règle (juste = points)
        self::assertSame(1.0, self::points($exam, 1, [0]));
        self::assertSame(-1.0, self::points($exam, 1, [1]));
        // Section : juste=2 ; réponse B : points=-3
        self::assertSame(2.0, self::points($exam, 2, [0]));
        self::assertSame(-3.0, self::points($exam, 2, [1]));
        // Section : toutourien=3
        self::assertSame(3.0, self::points($exam, 3, [0]));
        self::assertSame(0.0, self::points($exam, 3, [0, 1]));
        // Question : retrait=4 remplace le tout ou rien de la section
        self::assertSame(3.0, self::points($exam, 4, [0, 1]));
    }

    public function testMaximumFollowsTheStrategies(): void
    {
        $exam = self::exam();
        $scoring = new ExamScoring($exam);

        self::assertSame([1.0, 2.0, 3.0, 4.0], array_map($scoring->max(...), $exam->getQuestions()));
        self::assertSame(10.0, $scoring->total());
        self::assertSame(['Question 4 : 4 points d\'après son barème, 3 points dans le sujet.'], $scoring->problems());
        self::assertTrue($scoring->isDetailed(QuestionType::Multiple));
    }

    public function testWithoutStrategyNothingIsDetailed(): void
    {
        $exam = new Exam(new User(), 'Simple');
        $exam->addItem(new Question(QuestionType::Single, 'Q', 1.0));
        $scoring = new ExamScoring($exam);

        self::assertFalse($scoring->isDetailed(QuestionType::Single));
        self::assertSame([], $scoring->problems());
    }

    public function testStrategiesRoundTripInTheEditorModel(): void
    {
        $exam = self::exam();
        $items = (new SubjectMapper())->toArray($exam);

        self::assertSame(['k' => 'sec', 't' => 'Partie B', 'ss' => 'juste=2', 'sm' => 'toutourien=3'], $items[1]);
        self::assertSame('points=-3', $items[2]['a'][1]['s'] ?? null);
        self::assertSame('retrait=4', $items[4]['s'] ?? null);
        self::assertArrayNotHasKey('s', $items[0]);
    }
}
