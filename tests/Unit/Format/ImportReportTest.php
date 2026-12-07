<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Format\ImportReport;
use App\Format\ImportResult;
use PHPUnit\Framework\TestCase;

final class ImportReportTest extends TestCase
{
    public function testErrorsAreLocatedByTheirLine(): void
    {
        $result = new ImportResult([['k' => 'q'], ['k' => 'q']], lines: [3, 9], notes: [['line' => 5, 'message' => 'doublon.']]);
        $report = ImportReport::fromProblems($result, [2 => 'trop de réponses.']);

        self::assertSame([['line' => 9, 'position' => 2, 'message' => 'trop de réponses.']], $report->errors);
        self::assertTrue($report->isLocated());
        self::assertSame('Ligne 9 : Trop de réponses.', ImportReport::describe(9, 'trop de réponses.', 2));
        self::assertSame('Élément 2 : Trop de réponses.', ImportReport::describe(null, 'trop de réponses.', 2));
    }

    public function testWithoutLinesTheReportIsNotLocated(): void
    {
        $report = ImportReport::fromProblems(new ImportResult([['k' => 'q']]), [1 => 'illisible.']);

        self::assertNull($report->errors[0]['line']);
        self::assertFalse($report->isLocated());
    }

    public function testAnnotatedTextCommentsEachLineAndCanBeAnnotatedAgain(): void
    {
        $report = new ImportReport([['line' => 2, 'position' => 1, 'message' => 'trop de réponses.']], [['line' => 3, 'message' => 'doublon.']]);
        $annotated = $report->annotate("Titre\n* Q ?\n+ a\n");

        self::assertSame("Titre\n# Tickly, erreur : trop de réponses.\n* Q ?\n# Tickly, remarque : doublon.\n+ a\n", $annotated);

        // Fichier annoté renvoyé tel quel : les anciens commentaires sont remplacés, pas empilés
        $again = new ImportReport([['line' => 3, 'position' => 1, 'message' => 'trop de réponses.']]);
        self::assertSame("Titre\n# Tickly, erreur : trop de réponses.\n* Q ?\n+ a\n", $again->annotate($annotated));
    }
}
