<?php

declare(strict_types=1);

namespace App\Tests\Unit\Exam;

use App\Exam\RichText;
use PHPUnit\Framework\TestCase;

/** Mêmes cas que assets/vue/lib/richText.test.js. */
final class RichTextTest extends TestCase
{
    public function testPlainTextIsOneToken(): void
    {
        self::assertSame([['t' => 'Soit $x$.']], RichText::tokens('Soit $x$.'));
        self::assertFalse(RichText::hasCode('Soit $x$.'));
    }

    public function testBlockAbsorbsSurroundingNewlines(): void
    {
        self::assertSame(
            [['t' => 'Avant'], ['c' => "a\n  b", 'lang' => 'c++', 'b' => true], ['t' => 'Après']],
            RichText::tokens("Avant\n```C++\na\n  b\n```\nAprès"),
        );
    }

    public function testUnclosedFenceStaysText(): void
    {
        self::assertSame([['t' => "```\nx"]], RichText::tokens("```\nx"));
    }

    public function testFence(): void
    {
        self::assertTrue(RichText::isFence('  ```js'));
        self::assertFalse(RichText::isFence('`x`'));
    }
}
