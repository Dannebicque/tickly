<?php

declare(strict_types=1);

namespace App\Tests\Unit\Retention;

use App\Retention\ScanRetention;
use PHPUnit\Framework\TestCase;

final class ScanRetentionTest extends TestCase
{
    public function testErasureComesSixMonthsAfterUpload(): void
    {
        $uploaded = new \DateTimeImmutable('2026-01-10 09:00');

        self::assertSame('2026-07-10', ScanRetention::erasesAt($uploaded)->format('Y-m-d'));
        // Avertissement parti à temps : la date ne bouge pas
        self::assertSame('2026-07-10', ScanRetention::erasesAt($uploaded, new \DateTimeImmutable('2026-06-26'))->format('Y-m-d'));
        // Avertissement tardif : toujours 14 jours de préavis
        self::assertSame('2026-07-15', ScanRetention::erasesAt($uploaded, new \DateTimeImmutable('2026-07-01'))->format('Y-m-d'));
    }

    public function testWarningStartsFourteenDaysBefore(): void
    {
        $uploaded = new \DateTimeImmutable('2026-01-10 09:00');

        self::assertFalse(ScanRetention::isSoon($uploaded, new \DateTimeImmutable('2026-06-25 09:00')));
        self::assertTrue(ScanRetention::isSoon($uploaded, new \DateTimeImmutable('2026-06-26 09:00')));
    }
}
