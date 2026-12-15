<?php

declare(strict_types=1);

namespace App\Tests\Unit\Print;

use App\Print\CopyLayout;
use PHPUnit\Framework\TestCase;

final class CopyLayoutTest extends TestCase
{
    public function testPagesOfEachCopyFromTheTypstQuery(): void
    {
        // Copie 1 : pages 1 à 3 (cases en pages 1 et 2, verso blanc) ; copie 2 : pages 4 à 7, énoncé sans case
        // en pages 4 et 5 (feuille réponse à part), cases en pages 6 et 7
        $layout = $this->layout([
            'copies' => [['copy' => '0002', 'page' => 4], ['copy' => '0001', 'page' => 1]],
            'boxes' => [
                ['page' => 1], ['page' => 1], ['page' => 2],
                ['page' => 6], ['page' => 7],
                ['page' => 'x'], 'rien',
            ],
        ]);

        self::assertNotNull($layout);
        self::assertSame([1, 2], $layout->copies());
        self::assertSame([1 => [1, 2], 2 => [3, 4]], $layout->answerPages());
        self::assertSame([1 => 2, 2 => 4], $layout->pagesPerCopy());
    }

    public function testCopyWithoutBoxesCountsOnePage(): void
    {
        $layout = $this->layout(['copies' => [['copy' => 1, 'page' => 1]], 'boxes' => []]);

        self::assertNotNull($layout);
        self::assertSame([1 => []], $layout->answerPages());
        self::assertSame([1 => 1], $layout->pagesPerCopy());
    }

    public function testMissingOrInvalidFile(): void
    {
        self::assertNull(CopyLayout::fromFile(null));
        self::assertNull(CopyLayout::fromFile('/nulle/part.json'));
        self::assertNull($this->layout(['copies' => [], 'boxes' => []]));
        self::assertNull($this->layout(['boxes' => []]));
    }

    /** @param array<mixed> $data */
    private function layout(array $data): ?CopyLayout
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'layout');
        file_put_contents($path, json_encode($data));
        try {
            return CopyLayout::fromFile($path);
        } finally {
            unlink($path);
        }
    }
}
