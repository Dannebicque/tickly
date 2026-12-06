<?php

declare(strict_types=1);

namespace App\Tests\Unit\Print;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\SubjectMapper;
use App\Print\AnswerKeyBuilder;
use App\Print\CopyBuilder;
use App\Twig\FormatExtension;
use PHPUnit\Framework\TestCase;

final class AnswerKeyBuilderTest extends TestCase
{
    private function exam(): Exam
    {
        $exam = (new Exam(new User(), 'Contrôle'))->setShuffleSeed(1234);
        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'e' => 'Capitale ?', 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => [['t' => 'Paris', 'ok' => true], ['t' => 'Lyon', 'ok' => false], ['t' => 'Lille', 'ok' => false]]],
            ['k' => 'q', 'e' => 'Pairs ?', 'ty' => 'm', 'p' => 2, 'g' => false, 'a' => [['t' => '2', 'ok' => true], ['t' => '3', 'ok' => false], ['t' => '4', 'ok' => true]]],
            ['k' => 'q', 'e' => 'Aucune', 'ty' => 'm', 'p' => 1, 'g' => false, 'a' => [['t' => 'x', 'ok' => false], ['t' => 'y', 'ok' => false]]],
            ['k' => 'q', 'e' => 'Expliquez.', 'ty' => 'o', 'p' => 3, 'g' => false, 'l' => 4, 'a' => []],
        ]);
        $exam->getSettings()->copies = 5;

        return $exam;
    }

    public function testCorrectAnswersOfTheSubject(): void
    {
        $data = (new AnswerKeyBuilder(new FormatExtension()))->build($this->exam());

        self::assertSame([1, 2, 3, 4], array_column($data['questions'], 'n'));
        self::assertSame([[['t' => 'Paris']]], $data['questions'][0]['ok']);
        self::assertCount(2, $data['questions'][1]['ok']);
        self::assertSame([], $data['questions'][2]['ok']);
        self::assertSame('o', $data['questions'][3]['ty']);
    }

    public function testLettersFollowEachPrintedCopy(): void
    {
        $exam = $this->exam();
        $data = (new AnswerKeyBuilder(new FormatExtension()))->build($exam);

        self::assertSame(['0001', '0002', '0003', '0004', '0005'], array_column($data['copies'], 'no'));
        foreach ($data['copies'] as $i => $copy) {
            $key = CopyBuilder::answerKey($exam, $i + 1);
            self::assertCount(4, $copy['cells']);
            foreach ($key as $number => $entry) {
                $cell = $copy['cells'][$number - 1];
                $expected = match ($entry['index']) {
                    1 => 1,
                    2 => 2,
                    3 => '–',
                    default => 'R',
                };
                if (\is_int($expected)) {
                    // Les lettres désignent les bonnes réponses à leur place sur cette copie
                    self::assertSame($expected, \strlen($cell));
                    foreach (str_split($cell) as $letter) {
                        $original = $entry['order'][strpos('ABCDEFGHIJ', $letter)];
                        self::assertTrue($entry['question']->getAnswers()->getValues()[$original]->isCorrect());
                    }
                } else {
                    self::assertSame($expected, $cell);
                }
            }
        }
    }
}
