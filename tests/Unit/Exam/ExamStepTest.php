<?php

declare(strict_types=1);

namespace App\Tests\Unit\Exam;

use App\Exam\ExamStep;
use PHPUnit\Framework\TestCase;

final class ExamStepTest extends TestCase
{
    public function testPreviousAndNextFollowTheLine(): void
    {
        self::assertNull(ExamStep::Questions->previous());
        self::assertSame(ExamStep::Layout, ExamStep::Questions->next());
        self::assertSame(ExamStep::Scans, ExamStep::Verification->previous());
        self::assertSame(ExamStep::Identification, ExamStep::Verification->next());
        self::assertSame(ExamStep::Identification, ExamStep::Grades->previous());
        self::assertNull(ExamStep::Grades->next());
    }
}
