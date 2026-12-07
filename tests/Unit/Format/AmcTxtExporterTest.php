<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\MultipleChoiceRule;
use App\Exam\SubjectMapper;
use App\Format\AmcTxtExporter;
use App\Format\AmcTxtImporter;
use App\Grading\ExamScoring;
use PHPUnit\Framework\TestCase;

final class AmcTxtExporterTest extends TestCase
{
    private static function exam(): Exam
    {
        $exam = new Exam(new User(), 'Contrôle');
        $exam->getScoring()->multipleRule = MultipleChoiceRule::AllOrNothing;
        $exam->getScoring()->singleStrategy = 'm=-0.5';
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'Partie A', 'sm' => 'haut=3'],
            ['k' => 'q', 'ty' => 'u', 'p' => 2, 'e' => 'Dérivée de $x^2$ ?', 'a' => [['t' => '$2x$', 'ok' => true], ['t' => '$x$', 'ok' => false, 's' => '-1']]],
            ['k' => 'q', 'ty' => 'm', 'p' => 3, 'e' => 'Lesquels ?', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false], ['t' => 'C', 'ok' => true]]],
            ['k' => 'q', 'ty' => 'o', 'p' => 2, 'e' => 'Justifiez.', 'a' => [], 'l' => 4],
        ]);

        return $exam;
    }

    public function testEachQuestionCarriesItsWholeStrategy(): void
    {
        $text = (new AmcTxtExporter())->export(self::exam());

        self::assertStringContainsString("Title: Contrôle\n", $text);
        self::assertStringContainsString("*( Partie A\n", $text);
        self::assertStringContainsString("*{b=2,m=-0.5} Dérivée de [[x^2]] ?\n+ [[2x]]\n-{-1} [[x]]\n", $text);
        // Règle « tout ou rien » remplacée par le haut=3 de la section
        self::assertStringContainsString('**{haut=3} Lesquels ?', $text);
        self::assertStringContainsString("*<lines=4> Justifiez.\n-[0]{0} 0\n", $text);
        self::assertStringContainsString("+[2]{2} 2\n\n*)\n", $text);
    }

    public function testExportThenImportKeepsThePoints(): void
    {
        $exam = self::exam();
        $result = (new AmcTxtImporter())->parse((new AmcTxtExporter())->export($exam));
        $copy = new Exam(new User(), 'Copie');
        (new SubjectMapper())->replace($copy, $result->items);

        $before = array_map((new ExamScoring($exam))->max(...), $exam->getQuestions());
        $after = array_map((new ExamScoring($copy))->max(...), $copy->getQuestions());
        self::assertSame($before, $after);
        self::assertSame([2.0, 3.0, 2.0], $after);
    }
}
