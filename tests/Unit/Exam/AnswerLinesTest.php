<?php

declare(strict_types=1);

namespace App\Tests\Unit\Exam;

use App\Entity\Question;
use App\Exam\AnswerLines;
use App\Exam\QuestionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnswerLinesTest extends TestCase
{
    public function testDefaultsAreThoseOfThePrintedCopy(): void
    {
        $rendering = json_decode((string) file_get_contents(\dirname(__DIR__, 3).'/templates/typst/rendu.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(
            ['count' => AnswerLines::DEFAULT_COUNT, 'height' => AnswerLines::DEFAULT_HEIGHT, 'dots' => AnswerLines::DEFAULT_DOTS],
            ['count' => $rendering['answerLines']['count'], 'height' => (float) $rendering['answerLines']['height'], 'dots' => $rendering['answerLines']['dots']],
            'App\Exam\AnswerLines et templates/typst/rendu.json doivent garder les mêmes valeurs par défaut',
        );
    }

    public function testQuestionWithoutChoiceGetsTheDefaults(): void
    {
        $lines = AnswerLines::of(new Question(QuestionType::Open));

        self::assertSame([5, 8.0, true], [$lines->count, $lines->height, $lines->dots]);

        $lines = AnswerLines::of((new Question(QuestionType::Open))->setLines(3)->setLineHeight(5.0)->setDottedLines(false));
        self::assertSame([3, 5.0, false], [$lines->count, $lines->height, $lines->dots]);
    }

    /** @return iterable<string, array{string, ?float}> */
    public static function lengths(): iterable
    {
        yield 'centimètres' => ['0.5cm', 5.0];
        yield 'virgule et espace' => ['1,2 cm', 12.0];
        yield 'millimètres' => ['7mm', 7.0];
        yield 'points TeX' => ['24pt', 8.5];
        yield 'pouce' => ['0.5in', 12.5];
        yield 'em : dépend de la police' => ['1em', null];
        yield 'commande' => ['\baselineskip', null];
    }

    #[DataProvider('lengths')]
    public function testLatexLengthsAreReadInMillimetres(string $length, ?float $expected): void
    {
        self::assertSame($expected, AnswerLines::millimetres($length));
    }

    public function testAmcLengthIsWrittenInCentimetres(): void
    {
        self::assertSame('0.8cm', AnswerLines::amcLength(8.0));
        self::assertSame('1cm', AnswerLines::amcLength(10.0));
        self::assertSame('0.75cm', AnswerLines::amcLength(7.5));
    }
}
