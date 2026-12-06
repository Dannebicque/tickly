<?php

declare(strict_types=1);

namespace App\Tests\Unit\Print;

use App\Command\ExampleDataCommand;
use App\Demo\DemoData;
use App\Exam\SubjectMapper;
use App\Print\CopyBuilder;
use App\Print\PageCode;
use App\Twig\FormatExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PageCodeTest extends TestCase
{
    /** Même vecteur que scanner/tests/test_pagecode.py : les deux implémentations doivent s'accorder. */
    public function testKnownVector(): void
    {
        self::assertSame('TK1:E42:C12:P3:B47C33', PageCode::content(42, 1234, 12, 3));
        self::assertSame(['exam' => 42, 'copy' => 12, 'page' => 3], PageCode::parse('TK1:E42:C12:P3:B47C33', 1234));
    }

    #[TestWith(['TK1:E42:C12:P3:B47C33', 1])] // autre graine : autre épreuve ou autre instance
    #[TestWith(['TK1:E42:C12:P4:B47C33', 1234])] // page modifiée
    #[TestWith(['TK1:E42:C12:P3:b47c33', 1234])]
    #[TestWith(['TK2:E42:C12:P3:B47C33', 1234])]
    #[TestWith(['', 1234])]
    public function testRejectsForeignOrDamagedCodes(string $content, int $seed): void
    {
        self::assertNull(PageCode::parse($content, $seed));
    }

    public function testMatrixHasFixedSizeAndQuietZone(): void
    {
        $small = PageCode::matrix(PageCode::content(1, 1, 1, 1));
        $large = PageCode::matrix(PageCode::content(2_147_483_647, 2_147_483_647, 2000, 512));

        self::assertCount(33, $small); // version 3 (29 modules) + 2 × 2 de marge
        self::assertCount(33, $large);
        self::assertSame(33, \strlen($small[0]));
        self::assertSame(str_repeat('0', 33), $small[0]);
        self::assertSame('00', substr($small[10], 0, 2));
        self::assertSame('1111111', substr($small[2], 2, 7)); // motif de repérage en haut à gauche
    }

    public function testEveryPageOfEveryCopyHasItsOwnCode(): void
    {
        $exam = (new DemoData())->exam('derivation')->setShuffleSeed(7);
        (new SubjectMapper())->replace($exam, (new DemoData())->subject());
        $copies = (new CopyBuilder(new FormatExtension()))->build($exam, [1, 2], 3)['copies'];

        self::assertCount(3, $copies[0]['qr']);
        $all = array_map(static fn (array $rows): string => implode('', $rows), [...$copies[0]['qr'], ...$copies[1]['qr']]);
        self::assertCount(6, array_unique($all));
    }

    public function testExampleDataIsUpToDate(): void
    {
        $command = new ExampleDataCommand(new DemoData(), new SubjectMapper(), new CopyBuilder(new FormatExtension()));

        self::assertSame(
            $command->json(),
            file_get_contents(\dirname(__DIR__, 3).'/templates/typst/exemple.json'),
            'templates/typst/exemple.json n\'est plus à jour : lancez « bin/console app:copie:exemple ».',
        );
    }
}
