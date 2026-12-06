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
        $numbers = [];
        foreach ((new DemoData())->scanPages() as $page) {
            if (1 === $page['page']) {
                $numbers[$page['copy']] = $page['studentNumber'];
            }
        }

        self::assertCount(51, $numbers, 'Une page d\'identification par copie, de 1 à 51.');
        self::assertSame('22134223', $numbers[12]);
        self::assertSame('22134223', $numbers[44]);
        self::assertNull($numbers[31], 'Numéro incomplet, à vérifier.');
        self::assertNotContains('22134229', $numbers, 'Rose Roux n\'a pas de copie.');
        self::assertCount(49, array_unique(array_filter($numbers)), '48 élèves reconnus et Gabriel Durand, deux fois.');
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
