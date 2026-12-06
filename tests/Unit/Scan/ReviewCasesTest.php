<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scan;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Entity\User;
use App\Scan\ReviewCases;
use PHPUnit\Framework\TestCase;

final class ReviewCasesTest extends TestCase
{
    public function testGradeBoxAndIdentityWithTwoDigitsInAColumn(): void
    {
        $boxes = [
            ['kind' => 'grade', 'x' => 170, 'y' => 200, 'size' => 4, 'question' => 6, 'value' => '1.5', 'state' => 'doubtful', 'fill' => 0.3],
            ['kind' => 'id', 'x' => 140, 'y' => 40, 'size' => 4.6, 'digit' => 0, 'value' => '2', 'state' => 'checked'],
            ['kind' => 'id', 'x' => 146, 'y' => 40, 'size' => 4.6, 'digit' => 1, 'value' => '1', 'state' => 'checked'],
            ['kind' => 'id', 'x' => 146, 'y' => 46, 'size' => 4.6, 'digit' => 1, 'value' => '3', 'state' => 'checked'],
            ['kind' => 'id', 'x' => 152, 'y' => 46, 'size' => 4.6, 'digit' => 2, 'value' => '3', 'state' => 'doubtful'],
        ];
        $review = [
            ['reason' => 'doubtful', 'kind' => 'grade', 'question' => 6, 'value' => '1.5'],
            ['reason' => 'id-several', 'kind' => 'id', 'digit' => 1],
            ['reason' => 'doubtful', 'kind' => 'id', 'digit' => 2, 'value' => '3'],
        ];
        $cases = $this->cases($boxes, $review);

        self::assertSame(['box:0', 'id'], array_column($cases, 'key'));
        self::assertSame(['grade', 6, '1.5', 30], [$cases[0]['kind'], $cases[0]['question'], $cases[0]['value'], $cases[0]['fill']]);
        // Colonne 1 : deux chiffres cochés ; colonne 2 : rien de sûr
        self::assertSame('2??', $cases[1]['read']);
        self::assertSame(3, $cases[1]['digits']);
        self::assertCount(4, $cases[1]['marks'], 'Les cases cochées ou douteuses de la grille sont entourées.');
        self::assertSame(2, ReviewCases::pendingCount($cases));
    }

    public function testDecisionValuesAreChecked(): void
    {
        $several = ['type' => 'several', 'answers' => [0, 2]];
        self::assertSame([2], ReviewCases::validValue($several, 2));
        self::assertSame([null], ReviewCases::validValue($several, null));
        self::assertNull(ReviewCases::validValue($several, 1));
        self::assertSame([true], ReviewCases::validValue(['type' => 'box'], true));
        self::assertNull(ReviewCases::validValue(['type' => 'box'], 1));
        self::assertSame(['01234567'], ReviewCases::validValue(['type' => 'id', 'digits' => 8], '01234567'));
        self::assertNull(ReviewCases::validValue(['type' => 'id', 'digits' => 8], '0123456a'));
        // Le nombre de chiffres est celui de la grille imprimée
        self::assertSame(['123456'], ReviewCases::validValue(['type' => 'id', 'digits' => 6], '123456'));
        self::assertNull(ReviewCases::validValue(['type' => 'id', 'digits' => 6], '01234567'));
    }

    /**
     * @param list<array<string, mixed>> $boxes
     * @param list<array<string, mixed>> $review
     *
     * @return list<array<string, mixed>>
     */
    private function cases(array $boxes, array $review): array
    {
        $file = new ScanFile(new Exam(new User()), 'scan.pdf', 'scan.pdf');
        $file->addPage(ScanPage::fromReading($file, ['filePage' => 1, 'status' => 'ok', 'copy' => 9, 'page' => 2, 'boxes' => $boxes, 'review' => $review]));

        return ReviewCases::of([$file], static fn (ScanPage $page): ?string => null);
    }
}
