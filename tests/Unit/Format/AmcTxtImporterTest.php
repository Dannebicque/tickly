<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Format\AmcTxtImporter;
use PHPUnit\Framework\TestCase;

final class AmcTxtImporterTest extends TestCase
{
    private const SAMPLE = <<<'TXT'
        # AMC-TXT source
        PaperSize: A4
        Lang: FR
        Title: Contrôle de géographie
        Presentation: Répondez aux questions.
        Une seule réponse juste par question.

        *( Les capitales
        * Quelle est la [*capitale*] du Cameroun ?
        + Yaoundé
        - Douala

        *{b=2,m=-1} Quelle est la capitale de la France ?
        + Paris
        -{-2} New York
        *)

        **[ordered,horiz,id=positive]{haut=3} Parmi ces nombres, lesquels sont positifs ?
        + 2
        - -2
        + [[\pi]]

        *<lines=4> Décrivez la Lune.
        ![height=2cm]images/lune.png!
        -[O]{0} O
        +[V]{2} V

        * Vous connaissez Georges Gershwin :
          il est compositeur.
        + Vrai
        - Faux
        TXT;

    public function testGroupsQuestionsAndAnswersAreRead(): void
    {
        $result = (new AmcTxtImporter())->parse(self::SAMPLE);
        $items = $result->items;

        self::assertSame(['sec', 'q', 'q', 'q', 'q', 'q'], array_column($items, 'k'));
        self::assertSame('Les capitales', $items[0]['t']);

        self::assertSame('u', $items[1]['ty']);
        self::assertSame('Quelle est la capitale du Cameroun ?', $items[1]['e'], 'Mise en forme AMC retirée');
        self::assertSame([['t' => 'Yaoundé', 'ok' => true], ['t' => 'Douala', 'ok' => false]], $items[1]['a']);

        self::assertSame(2.0, $items[2]['p'], 'b=2 donne les points');
        self::assertSame('New York', $items[2]['a'][1]['t'], 'Barème de réponse retiré');

        self::assertSame('m', $items[3]['ty']);
        self::assertSame(3.0, $items[3]['p']);
        self::assertSame('$\pi$', $items[3]['a'][2]['t']);

        self::assertSame('o', $items[4]['ty']);
        self::assertSame(4, $items[4]['l']);
        self::assertSame([], $items[4]['a'], 'Les cases du correcteur ne deviennent pas des réponses');

        self::assertSame('Vous connaissez Georges Gershwin : il est compositeur.', $items[5]['e']);
        self::assertSame(5, $result->questionCount());
    }

    public function testWarningsExplainWhatWasNotKept(): void
    {
        $warnings = implode("\n", (new AmcTxtImporter())->parse(self::SAMPLE)->warnings);

        self::assertStringContainsString('Barèmes AMC', $warnings);
        self::assertStringContainsString('1 image(s)', $warnings);
    }

    public function testHeadersAndCommentsAreNotQuestions(): void
    {
        $result = (new AmcTxtImporter())->parse("Title: X\nPresentation: texte\nsuite\n# commentaire\n");

        self::assertSame([], $result->items);
    }
}
