<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Demo\DemoData;
use App\Format\TicklyText;
use PHPUnit\Framework\TestCase;

/** Même grammaire que assets/vue/lib/textFormat.js (mêmes cas que textFormat.test.js). */
final class TicklyTextTest extends TestCase
{
    private const SAMPLE = <<<'TXT'
        ## Partie A

        # Dérivée de $x^2$ ? {1 pt}
        + $2x$
        - $x$

        >>> Une fonction
        On pose $f(x)=x^3$.

        # Intervalles ? {multiple, 2 pts}
        + A
        - B
        + C

        # Justifiez. {rédigée, 6 lignes, 3 pts}

        <<<
        TXT;

    public function testSectionsSharedTextsAndQuestionTypes(): void
    {
        $items = (new TicklyText())->parse(self::SAMPLE)->items;

        self::assertSame(['sec', 'q', 'grp', 'q', 'q'], array_column($items, 'k'));
        self::assertSame('On pose $f(x)=x^3$.', $items[2]['x']);
        self::assertSame('m', $items[3]['ty']);
        self::assertTrue($items[3]['g']);
        self::assertSame('o', $items[4]['ty']);
        self::assertSame(6, $items[4]['l']);
        self::assertSame(3.0, $items[4]['p']);
    }

    public function testAnswerLinesRoundTrip(): void
    {
        $text = "# Justifiez. {rédigée, 4 lignes de 7,5 mm, sans pointillés, 3 pts}\n\n# Expliquez. {rédigée, 2 lignes, 1 pt}";
        $items = (new TicklyText())->parse($text)->items;

        self::assertSame([4, 7.5, false], [$items[0]['l'], $items[0]['lh'], $items[0]['d']]);
        self::assertArrayNotHasKey('lh', $items[1]);
        self::assertArrayNotHasKey('d', $items[1]);
        self::assertSame($text, (new TicklyText())->serialize($items));
    }

    public function testRoundTripIsStable(): void
    {
        $format = new TicklyText();
        $once = $format->serialize($format->parse(self::SAMPLE)->items);

        self::assertSame($once, $format->serialize($format->parse($once)->items));
        self::assertStringContainsString('# Intervalles ? {multiple, 2 pts}', $once);
        self::assertStringContainsString('# Justifiez. {rédigée, 6 lignes, 3 pts}', $once);
    }

    public function testSeveralCorrectAnswersMakeAMultipleQuestion(): void
    {
        self::assertSame('m', (new TicklyText())->parse("# Q\n+ a\n+ b\n- c")->items[0]['ty']);
    }

    public function testPointsAcceptAComma(): void
    {
        self::assertSame(1.5, (new TicklyText())->parse("# Q {1,5 pt}\n+ a")->items[0]['p']);
    }

    public function testDemoSubjectSurvivesExportThenImport(): void
    {
        $format = new TicklyText();
        $subject = (new DemoData())->subject();
        $back = $format->parse($format->serialize($subject))->items;

        self::assertSame(array_column($subject, 'k'), array_column($back, 'k'));
        self::assertSame(array_column($subject, 'e'), array_values(array_filter(array_column($back, 'e'))));
    }

    public function testAmcStrategiesRoundTrip(): void
    {
        $text = "## Partie B {barème unique: b=2,m=-1; barème plusieurs: mz=3}\n\n# Intervalles ? {multiple, 2 pts, barème: formula=\"max(0,NBC-NMC)\"}\n+ A {barème: b=1}\n- B";
        $format = new TicklyText();
        $items = $format->parse($text)->items;

        self::assertSame(['k' => 'sec', 't' => 'Partie B', 'ss' => 'b=2,m=-1', 'sm' => 'mz=3'], $items[0]);
        self::assertSame('formula="max(0,NBC-NMC)"', $items[1]['s'] ?? null);
        self::assertSame(2.0, $items[1]['p']);
        self::assertSame([['t' => 'A', 'ok' => true, 's' => 'b=1'], ['t' => 'B', 'ok' => false]], $items[1]['a']);
        self::assertSame($text, $format->serialize($items));
    }

    public function testCodeBlocksKeepLinesAndIndentation(): void
    {
        $items = [
            ['k' => 'q', 'e' => "Que vaut `f(3)` ?\n```python\ndef f(x):\n    # carré\n    return x ** 2\n```\nUne seule réponse.", 'ty' => 'u', 'p' => 1.0, 'l' => 5, 'g' => false, 'a' => [['t' => '9', 'ok' => true], ['t' => '- 6', 'ok' => false]]],
            ['k' => 'q', 'e' => "```\n+ pas une réponse\n```", 'ty' => 'm', 'p' => 2.0, 'l' => 5, 'g' => false, 'a' => [['t' => 'a', 'ok' => true], ['t' => 'b', 'ok' => true]]],
            ['k' => 'grp', 't' => 'Programme', 'x' => "Soit :\n```js\nlet x = 1;\n```"],
        ];
        $format = new TicklyText();
        $text = $format->serialize($items);
        $back = $format->parse($text)->items;

        self::assertStringContainsString("# {multiple, 2 pts}\n```", $text);
        self::assertSame($items[0], $back[0]);
        self::assertSame($items[1]['e'], $back[1]['e']);
        self::assertCount(2, $back[1]['a']);
        self::assertSame($items[2]['x'], $back[2]['x']);
    }

    public function testAppendicesRoundTrip(): void
    {
        $text = "# Voir [annexe:programme]. {1 pt}\n+ a\n- b\n\n=== Programme officiel {programme}\nPremière ligne\n```\ncode\n```\n\n=== {carte}";
        $format = new TicklyText();
        $items = $format->parse($text)->items;

        self::assertSame(['k' => 'ann', 'id' => 'programme', 't' => 'Programme officiel', 'x' => "Première ligne\n```\ncode\n```"], $items[1]);
        self::assertSame(['k' => 'ann', 'id' => 'carte', 't' => '', 'x' => ''], $items[2]);
        self::assertSame($text, $format->serialize($items));
        // Sans clé : tirée du titre
        self::assertSame('cartes-du-monde', $format->parse('=== Cartes du monde')->items[0]['id']);
    }

    public function testOrderAndSectionInstructionsRoundTrip(): void
    {
        $text = "## Auto-évaluation {dans l'ordre; barème unique: juste=2}\nCochez **un seul** niveau.\n\n# Votre niveau ? {4 pts, dans l'ordre}\n- 0\n+ 4";
        $format = new TicklyText();
        $items = $format->parse($text)->items;

        self::assertSame(['k' => 'sec', 't' => 'Auto-évaluation', 'x' => 'Cochez **un seul** niveau.', 'o' => true, 'ss' => 'juste=2'], $items[0]);
        self::assertTrue($items[1]['o']);
        self::assertSame($text, $format->serialize($items));
        self::assertArrayNotHasKey('x', $format->parse("## Partie\n# Q\n+ a")->items[0], 'Pas de consigne : pas de clé x');
    }
}
