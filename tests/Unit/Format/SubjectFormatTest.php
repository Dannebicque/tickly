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
    #[TestWith(["\\begin{question}{q1}\n  Capitale ?\n  \\begin{choices}\\correctchoice{Paris}\\end{choices}\n\\end{question}", 'amc-latex'])]
    #[TestWith(["\\documentclass{article}\n\\usepackage{automultiplechoice}", 'amc-latex'])]
    #[TestWith(["\\element{geo}{\n\\begin{questionmult}{q2} Q \\end{questionmult}}", 'amc-latex'])]
    #[TestWith(["Title: Test\nLaTeX: 1\n* \\textbf{Question}\n+ oui", 'amc-txt'])]
    public function testFormatIsDetected(string $text, string $expected): void
    {
        self::assertSame($expected, SubjectFormat::detect($text)->value);
    }

    public function testLatexIsAnnotatedWithPercentComments(): void
    {
        self::assertSame('%', SubjectFormat::AmcLatex->comment());
        self::assertSame('tex', SubjectFormat::AmcLatex->extension());
        self::assertSame('#', SubjectFormat::AmcTxt->comment());
        self::assertSame('txt', SubjectFormat::Gift->extension());
    }
}
