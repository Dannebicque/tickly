<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Format\SubjectFormat;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SubjectFormatTest extends TestCase
{
    #[TestWith(["# Question {2 pts}\n+ oui\n- non", 'tickly'])]
    #[TestWith(["## Partie A\n# Q\n+ a", 'tickly'])]
    #[TestWith(["Title: Test\n* Question\n+ oui", 'amc-txt'])]
    #[TestWith(["**[ordered] Q\n+ a\n- b", 'amc-txt'])]
    #[TestWith(['::Q1:: Question {=oui ~non}', 'gift'])]
    #[TestWith(['Vrai ? {T}', 'gift'])]
    public function testFormatIsDetected(string $text, string $expected): void
    {
        self::assertSame($expected, SubjectFormat::detect($text)->value);
    }
}
