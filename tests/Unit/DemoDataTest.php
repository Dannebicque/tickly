<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Demo\DemoData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class DemoDataTest extends TestCase
{
    public function testDataIsDeterministic(): void
    {
        self::assertSame((new DemoData())->students(), (new DemoData())->students());
    }

    public function testSubjectTotalsNinePoints(): void
    {
        $demo = new DemoData();

        self::assertCount(6, $demo->questions());
        self::assertSame(9.0, $demo->totalPoints());
    }

    public function testGradesStayBetweenZeroAndTwenty(): void
    {
        foreach ((new DemoData())->students() as $student) {
            self::assertGreaterThanOrEqual(0, $student['grade']);
            self::assertLessThanOrEqual(20, $student['grade']);
        }
    }

    public function testIdentificationScenario(): void
    {
        $demo = new DemoData();
        $copies = array_column($demo->copies(), null, 'number');

        self::assertSame('conflict', $copies['0044']['mode']);
        self::assertSame('Gabriel', $copies['0012']['student']['firstName']);
        self::assertSame('Noah', $copies['0031']['student']['firstName']);
        self::assertCount(2, $demo->absentStudents());
    }

    public function testSampleExamForTheDesignSystem(): void
    {
        $exam = (new DemoData())->exam('derivation');

        self::assertSame('derivation', $exam->getSlug());
        self::assertSame(4, $exam->getStepsDone());
    }

    public function testUnknownExam(): void
    {
        $this->expectException(NotFoundHttpException::class);
        (new DemoData())->exam('nope');
    }
}
