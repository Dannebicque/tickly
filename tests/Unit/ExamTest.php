<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamStep;
use PHPUnit\Framework\TestCase;

final class ExamTest extends TestCase
{
    public function testStepsAreTheSevenStationsInOrder(): void
    {
        self::assertSame(7, ExamStep::count());
        self::assertSame(0, ExamStep::Questions->index());
        self::assertSame(5, ExamStep::Verification->number());
        self::assertSame('app_exam_mise_en_page', ExamStep::Layout->route());
    }

    public function testStepStates(): void
    {
        $exam = (new Exam(new User(), 'X'))->setStepsDone(4);

        self::assertSame('done', $exam->stepState(ExamStep::Scans));
        self::assertSame('next', $exam->stepState(ExamStep::Verification));
        self::assertSame('todo', $exam->stepState(ExamStep::Grades));
        self::assertSame(ExamStep::Verification, $exam->currentStep());
        self::assertFalse($exam->isFinished());
    }

    public function testFinishedExamStaysOnLastStep(): void
    {
        $exam = (new Exam(new User(), 'X'))->setStepsDone(7);

        self::assertTrue($exam->isFinished());
        self::assertSame(ExamStep::Grades, $exam->currentStep());
    }

    public function testCompletingAStepNeverGoesBack(): void
    {
        $exam = new Exam(new User(), 'X');
        $exam->completeStep(ExamStep::Layout);
        self::assertSame(2, $exam->getStepsDone());

        $exam->completeStep(ExamStep::Questions);
        self::assertSame(2, $exam->getStepsDone());
    }
}
