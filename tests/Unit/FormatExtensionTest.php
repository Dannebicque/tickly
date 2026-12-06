<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Twig\FormatExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FormatExtensionTest extends TestCase
{
    #[TestWith([13.25, '13,25'])]
    #[TestWith([12.0, '12'])]
    #[TestWith([7.5, '7,5'])]
    #[TestWith([0, '0'])]
    public function testFrenchNumbers(float|int $value, string $expected): void
    {
        self::assertSame($expected, (new FormatExtension())->frNumber($value));
    }

    public function testFrenchDates(): void
    {
        $format = new FormatExtension();

        self::assertSame('1er décembre 2026', $format->frDate(new \DateTimeImmutable('2026-12-01')));
        self::assertSame('17 août 2027', $format->frDate(new \DateTimeImmutable('2027-08-17')));
        self::assertSame('date à fixer', $format->frDate(null));
    }
}
