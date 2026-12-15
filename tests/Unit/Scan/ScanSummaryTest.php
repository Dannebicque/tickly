<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scan;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Entity\User;
use App\Scan\ScanSummary;
use PHPUnit\Framework\TestCase;

final class ScanSummaryTest extends TestCase
{
    public function testCountsCopiesPagesAndPointsToReview(): void
    {
        $exam = new Exam(new User(), 'Dérivation');
        $first = $this->file($exam, 'salle-A.pdf', [
            ['status' => 'ok', 'copy' => 1, 'page' => 1, 'boxes' => [[], [], []], 'review' => [['reason' => 'doubtful']]],
            ['status' => 'ok', 'copy' => 1, 'page' => 2, 'boxes' => [[]]],
            ['status' => 'blank'],
            ['status' => 'unaligned', 'copy' => 3, 'page' => 1],
        ]);
        // Même copie déposée deux fois, une page d'une autre épreuve, une page sans QR lisible
        $second = $this->file($exam, 'salle-B.pdf', [
            ['status' => 'ok', 'copy' => 1, 'page' => 2, 'boxes' => [[]]],
            ['status' => 'ok', 'copy' => 2, 'page' => 1, 'review' => [['reason' => 'id-missing', 'kind' => 'id', 'digit' => 0], ['reason' => 'id-several', 'kind' => 'id', 'digit' => 3], ['reason' => 'several-answers', 'kind' => 'answer']]],
            ['status' => 'foreign'],
            ['status' => 'unidentified'],
        ]);
        $waiting = new ScanFile($exam, 'salle-C.pdf', 'c.pdf');

        $summary = ScanSummary::of([$first, $second, $waiting]);

        self::assertSame(2, $summary->copiesReceived);
        self::assertSame(4, $summary->pagesRecognized);
        self::assertSame(2, $summary->pagesUnreadable);
        self::assertSame(1, $summary->pagesForeign);
        self::assertSame(1, $summary->pagesBlank);
        self::assertSame(['copie 1, page 2'], $summary->duplicates);
        self::assertSame(5, $summary->boxesRead);
        self::assertSame(3, $summary->toReview);
        self::assertSame(1, $summary->pending);
        self::assertSame([['file' => 'salle-A.pdf', 'page' => 4], ['file' => 'salle-B.pdf', 'page' => 4]], $summary->unreadable);
        self::assertTrue($summary->hasResults());
    }

    public function testMissingPagesOfTheCopiesReceived(): void
    {
        $exam = new Exam(new User(), 'Dérivation');
        // Copies de 3 pages, la 3e sans case (verso blanc) ; une copie de réserve n° 4
        $answerPages = [1 => [1, 2], 2 => [1, 2], 3 => [1, 2], 4 => [1, 2]];
        $first = $this->file($exam, 'salle-A.pdf', [
            ['status' => 'ok', 'copy' => 1, 'page' => 1],
            ['status' => 'ok', 'copy' => 1, 'page' => 2],
            ['status' => 'ok', 'copy' => 2, 'page' => 2],
            ['status' => 'unaligned', 'copy' => 3, 'page' => 1],
            ['status' => 'ok', 'copy' => 3, 'page' => 3],
        ]);

        $summary = ScanSummary::of([$first], $answerPages);

        self::assertSame([
            ['copy' => 2, 'missing' => [1], 'unreadable' => []],
            ['copy' => 3, 'missing' => [2], 'unreadable' => [1]],
        ], $summary->incomplete);
        self::assertSame(3, $summary->missingPageCount());
        self::assertSame([4], $summary->notReceived);

        // La page perdue arrive dans un second envoi, la page illisible est scannée à nouveau
        $second = $this->file($exam, 'retrouvees.pdf', [
            ['status' => 'ok', 'copy' => 2, 'page' => 1],
            ['status' => 'ok', 'copy' => 3, 'page' => 1],
        ]);
        $summary = ScanSummary::of([$first, $second], $answerPages);

        self::assertSame([['copy' => 3, 'missing' => [2], 'unreadable' => []]], $summary->incomplete);
        self::assertSame(1, $summary->missingPageCount());
    }

    public function testMissingPagesNeedTheLayout(): void
    {
        $summary = ScanSummary::of([$this->file(new Exam(new User()), 'a.pdf', [['status' => 'ok', 'copy' => 1, 'page' => 1]])]);

        self::assertSame([], $summary->incomplete);
        self::assertNull($summary->notReceived);
    }

    public function testNothingReceived(): void
    {
        $summary = ScanSummary::of([]);

        self::assertFalse($summary->hasResults());
        self::assertSame(0, $summary->pending);
    }

    public function testUnexpectedReaderValuesAreIgnored(): void
    {
        $file = new ScanFile(new Exam(new User()), 'x.pdf', 'x.pdf');
        $page = ScanPage::fromReading($file, ['filePage' => '2', 'status' => 'inconnu', 'copy' => '3', 'boxes' => 'rien', 'review' => [1, ['reason' => 'doubtful']]]);

        self::assertSame(0, $page->getFilePage());
        self::assertSame('unidentified', $page->getStatus()->value);
        self::assertNull($page->getCopyNumber());
        self::assertSame([], $page->getBoxes());
        self::assertSame([['reason' => 'doubtful']], $page->getReview());
    }

    /** @param list<array<string, mixed>> $pages */
    private function file(Exam $exam, string $name, array $pages): ScanFile
    {
        $file = new ScanFile($exam, $name, 'stocke.pdf');
        $file->startReading();
        foreach ($pages as $i => $page) {
            $file->addPage(ScanPage::fromReading($file, ['filePage' => $i + 1] + $page));
        }
        $file->markRead();

        return $file;
    }
}
