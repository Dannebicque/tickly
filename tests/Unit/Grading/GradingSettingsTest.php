<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\FinalGrade;
use App\Exam\QuestionCounting;
use App\Exam\SubjectMapper;
use App\Grading\GradingSettings;
use PHPUnit\Framework\TestCase;

final class GradingSettingsTest extends TestCase
{
    private static function exam(): Exam
    {
        $exam = new Exam(new User(), 'Barèmes');
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'Partie', 'ss' => 'juste=2', 'sm' => ''],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Q1', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false, 's' => 'points=-1']]],
            ['k' => 'q', 'ty' => 'o', 'p' => 3, 'e' => 'Q2', 'l' => 4],
        ]);

        return $exam;
    }

    public function testSettingsSurviveStorageAndApplyBack(): void
    {
        $exam = self::exam();
        $saved = GradingSettings::fromExam($exam);
        // Comme en session ou en base : passage par du JSON
        $restored = GradingSettings::fromArray(json_decode(json_encode($saved->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));
        self::assertTrue($saved->equals($restored));

        $trial = GradingSettings::fromExam($exam);
        $trial->scoring->finalGrade = FinalGrade::RawPoints;
        $trial->questions[0]->points = 2.0;
        $trial->questions[0]->setSingleCorrect(1);
        $trial->questions[1]->counting = QuestionCounting::Excluded;
        $trial->questions[1]->points = 5.0;
        self::assertFalse($saved->equals($trial));
        self::assertSame(FinalGrade::OutOf20Quarter, $exam->getScoring()->finalGrade, 'Un essai travaille sur une copie.');

        $trial->applyTo($exam);
        self::assertFalse($exam->getQuestions()[0]->getAnswers()[0]?->isCorrect());
        self::assertTrue($exam->getQuestions()[0]->getAnswers()[1]?->isCorrect());
        self::assertSame(3.0, $exam->getQuestions()[1]->getPoints(), 'Les points d\'une question rédigée sont imprimés.');
        self::assertSame([1 => QuestionCounting::Excluded], $exam->getQuestionCountings());

        $restored->applyTo($exam);
        self::assertTrue($saved->equals(GradingSettings::fromExam($exam)));
    }

    public function testSettingsOfAnotherSubjectAreRefused(): void
    {
        $this->expectException(\LogicException::class);
        GradingSettings::fromExam(self::exam())->applyTo(new Exam(new User(), 'Vide'));
    }
}
