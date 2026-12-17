<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\AnswerSheet;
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
        $exam->getScoring()->singleStrategy = 'faux=-0.5';
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'Partie A', 'sm' => 'retrait=3'],
            ['k' => 'q', 'ty' => 'u', 'p' => 2, 'e' => 'Dérivée de $x^2$ ?', 'a' => [['t' => '$2x$', 'ok' => true], ['t' => '$x$', 'ok' => false, 's' => 'points=-1']]],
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
        self::assertStringContainsString("*{b=2,m=-0.5} Dérivée de [[x^2]] ?\n+ [[2x]]\n-{b=-1} [[x]]\n", $text);
        // Règle « tout ou rien » remplacée par le retrait=3 de la section, traduit en haut=3
        self::assertStringContainsString('**{haut=3} Lesquels ?', $text);
        self::assertStringContainsString("*<lines=4,lineheight=0.8cm,dots=true> Justifiez.\n-[0]{0} 0\n", $text);
        self::assertStringContainsString("+[2]{2} 2\n\n*)\n", $text);
    }

    public function testCodeIsWrittenInTypewriterFont(): void
    {
        $exam = new Exam(new User(), 'Code');
        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => "Que vaut `f(3)` ?\n```python\ndef f(x):\n    return x ** 2\n```\nUne réponse.", 'a' => [['t' => '`9`', 'ok' => true], ['t' => '6', 'ok' => false]]],
        ]);
        $text = (new AmcTxtExporter())->export($exam);

        self::assertStringContainsString('Que vaut [|f(3)|] ? [|def f(x):|] [|return x ** 2|] Une réponse.', $text);
        self::assertStringContainsString("+ [|9|]\n", $text);

        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Voir ![Courbe de f](0123456789abcdef.png) ci-dessus.', 'a' => [['t' => 'a', 'ok' => true]]],
        ]);
        self::assertStringContainsString('Voir (image : Courbe de f) ci-dessus.', (new AmcTxtExporter())->export($exam));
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

    public function testSettingsWithoutEquivalentAreReported(): void
    {
        $exam = new Exam(new User(), 'Contrôle');
        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'ty' => 'm', 'p' => 2, 'e' => 'Q', 's' => 'retrait=2, parerreur=0.5, plafond=arrondi(POINTS)', 'a' => [['t' => 'A', 'ok' => true], ['t' => 'B', 'ok' => false]]],
        ]);
        $text = (new AmcTxtExporter())->export($exam);

        self::assertStringContainsString('# Barème non exporté : « plafond=arrondi(POINTS) » non exporté.', $text);
        self::assertStringContainsString('**{formula="(2)-(0.5)*(NBC-NB+NM)",p=0} Q', $text);
    }

    public function testOrderSettingsAndStyleRoundTrip(): void
    {
        $exam = new Exam(new User(), 'Partiel');
        $exam->getSettings()->answerSheet = AnswerSheet::Inline;
        $exam->getSettings()->idDigits = 6;
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'Partie 3', 'x' => 'Cochez *un seul* niveau.', 'o' => true],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Votre **niveau** ?', 'o' => true, 'a' => [['t' => '0', 'ok' => false], ['t' => '4', 'ok' => true]]],
        ]);
        $text = (new AmcTxtExporter())->export($exam);

        self::assertStringContainsString("Code: 6\nShuffleQuestions: 1\nSeparateAnswerSheet: 0\n", $text);
        self::assertStringContainsString("*([shuffle=false] [*Partie 3*] Cochez [_un seul_] niveau.\n", $text);
        self::assertStringContainsString('*[ordered]{b=1,m=0} Votre [*niveau*] ?', $text);

        $result = (new AmcTxtImporter())->parse($text);
        self::assertSame(['k' => 'sec', 't' => 'Partie 3', 'x' => 'Cochez *un seul* niveau.', 'o' => true], $result->items[0]);
        self::assertSame('Votre **niveau** ?', $result->items[1]['e']);
        self::assertTrue($result->items[1]['o']);
        self::assertSame(['shuffleQuestions' => false, 'answerSheet' => 'inline', 'idDigits' => 6], $result->settings);
    }
}
