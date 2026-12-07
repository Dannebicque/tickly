<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading;

use App\Entity\Answer;
use App\Entity\Question;
use App\Entity\Scoring;
use App\Exam\FinalGrade;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Grading\FinalMarks;
use App\Grading\Grader;
use App\Grading\QuestionScore;
use App\Grading\Rules\FinalMark;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GraderTest extends TestCase
{
    /** @param list<bool> $correct */
    private static function question(QuestionType $type, float $points, array $correct): Question
    {
        $question = new Question($type, 'Énoncé', $points);
        foreach ($correct as $i => $isCorrect) {
            $question->addAnswer(new Answer('Réponse '.$i, $isCorrect));
        }

        return $question;
    }

    public function testSingleAnswerFollowsTheShuffledOrder(): void
    {
        // La bonne réponse (B d'origine) est affichée en premier sur cette copie
        $question = self::question(QuestionType::Single, 1, [false, true, false]);
        $scoring = new Scoring();

        self::assertEquals(new QuestionScore(1.0), Grader::score($question, [1, 0, 2], [0], [], false, $scoring));
        self::assertEquals(new QuestionScore(0.0), Grader::score($question, [1, 0, 2], [1], [], false, $scoring));
        self::assertEquals(new QuestionScore(0.0, QuestionScore::BLANK, true), Grader::score($question, [1, 0, 2], [], [], false, $scoring));
        self::assertEquals(new QuestionScore(0.0, QuestionScore::AMBIGUOUS), Grader::score($question, [1, 0, 2], [0, 1], [], false, $scoring));

        $scoring->singleWrongPenalty = 0.5;
        self::assertEquals(new QuestionScore(-0.5), Grader::score($question, [1, 0, 2], [2], [], false, $scoring));
    }

    /** @return iterable<string, array{MultipleChoiceRule, list<int>, float}> */
    public static function multipleCases(): iterable
    {
        // 4 cases, A et C justes, 2 points
        yield 'tout juste, tout ou rien' => [MultipleChoiceRule::AllOrNothing, [0, 2], 2.0];
        yield 'une case oubliée, tout ou rien' => [MultipleChoiceRule::AllOrNothing, [0], 0.0];
        yield 'une case oubliée, prorata' => [MultipleChoiceRule::Proportional, [0], 1.5];
        yield 'une case fausse en plus, prorata' => [MultipleChoiceRule::Proportional, [0, 1, 2], 1.5];
        yield 'une case oubliée, pénalité' => [MultipleChoiceRule::PenaltyPerWrongBox, [0], 1.0];
        yield 'trois cases fausses, pénalité plancher' => [MultipleChoiceRule::PenaltyPerWrongBox, [1, 3], 0.0];
    }

    /** @param list<int> $checked */
    #[DataProvider('multipleCases')]
    public function testMultipleAnswerRules(MultipleChoiceRule $rule, array $checked, float $expected): void
    {
        $scoring = new Scoring();
        $scoring->multipleRule = $rule;
        $question = self::question(QuestionType::Multiple, 2, [true, false, true, false]);

        self::assertSame($expected, Grader::score($question, [0, 1, 2, 3], $checked, [], false, $scoring)->points);
    }

    public function testBlankMultipleAnswerScoresOnlyWithoutRightAnswer(): void
    {
        $scoring = new Scoring();
        self::assertSame(0.0, Grader::score(self::question(QuestionType::Multiple, 2, [true, false]), [0, 1], [], [], false, $scoring)->points);
        self::assertSame(2.0, Grader::score(self::question(QuestionType::Multiple, 2, [false, false]), [0, 1], [], [], false, $scoring)->points);
    }

    public function testOpenQuestionTakesTheTeachersGrade(): void
    {
        $question = self::question(QuestionType::Open, 3, []);
        $scoring = new Scoring();

        self::assertEquals(new QuestionScore(2.5), Grader::score($question, [], [], [2.5], false, $scoring));
        self::assertEquals(new QuestionScore(0.0, QuestionScore::UNGRADED, true), Grader::score($question, [], [], [], false, $scoring));
        self::assertEquals(new QuestionScore(2.0, QuestionScore::AMBIGUOUS), Grader::score($question, [], [], [1.0, 2.0], false, $scoring));
    }

    public function testDoubtfulBoxIsFlagged(): void
    {
        $question = self::question(QuestionType::Single, 1, [true, false]);

        self::assertSame(QuestionScore::AMBIGUOUS, Grader::score($question, [0, 1], [0], [], true, new Scoring())->issue);
    }

    public function testFinalGradeRounding(): void
    {
        $rule = static function (FinalGrade $grade): FinalMark {
            $scoring = new Scoring();
            $scoring->finalGrade = $grade;

            return FinalMarks::of($scoring);
        };
        self::assertSame(13.25, $rule(FinalGrade::OutOf20Quarter)->mark(5.95, 9));
        self::assertSame(13.0, $rule(FinalGrade::OutOf20Half)->mark(5.95, 9));
        self::assertSame(5.95, $rule(FinalGrade::RawPoints)->mark(5.95, 9));
    }
}
