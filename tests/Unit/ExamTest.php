<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exam\Exam;
use App\Exam\ExamStep;
use PHPUnit\Framework\TestCase;

final class ExamTest extends TestCase
{
    public function testStepsAreTheSevenStationsInOrder(): void
    {
        self::assertSame(7, ExamStep::count());
        self::assertSame(ExamStep::Questions, ExamStep::cases()[0]);
        self::assertSame(5, ExamStep::Verification->number());
        self::assertSame('app_exam_mise_en_page', ExamStep::Layout->route());
    }

    public function testStepStates(): void
    {
        $exam = new Exam('x', 'X', 'Liste', 10, 'demain', 4);

        self::assertSame('done', $exam->stepState(ExamStep::Scans));
        self::assertSame('next', $exam->stepState(ExamStep::Verification));
        self::assertSame('todo', $exam->stepState(ExamStep::Grades));
        self::assertSame(ExamStep::Verification, $exam->currentStep());
        self::assertFalse($exam->isFinished());
    }

    public function testFinishedExamStaysOnLastStep(): void
    {
        $exam = new Exam('x', 'X', 'Liste', 10, 'hier', 7);

        self::assertTrue($exam->isFinished());
        self::assertSame(ExamStep::Grades, $exam->currentStep());
    }
}
