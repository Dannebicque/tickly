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
        self::assertSame('New York', $items[2]['a'][1]['t'], 'Barème de réponse retiré du texte');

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

        self::assertStringNotContainsString('barème', $warnings, 'Les barèmes sont repris');
        self::assertStringContainsString('1 image(s)', $warnings);
    }

    public function testScoringIsKept(): void
    {
        $result = (new AmcTxtImporter())->parse(self::SAMPLE);
        $items = $result->items;

        self::assertSame('juste=2, faux=-1', $items[2]['s']);
        self::assertSame('points=-2', $items[2]['a'][1]['s']);
        self::assertSame('retrait=3', $items[3]['s']);
        self::assertSame(3.0, $items[3]['p']);
        self::assertSame(2.0, $items[4]['p'], 'Question ouverte : la case du correcteur la plus haute');
        self::assertArrayNotHasKey('s', $items[1]);
        self::assertSame([], $result->scoring);
    }

    public function testDefaultScoringAndProblemsAreReported(): void
    {
        $result = (new AmcTxtImporter())->parse("DefaultScoringS: b=3,m=-1\nDefaultScoringM: zz=1\n\n* Q1\n+ a\n- b\n\n**{b=1,P=1} Q2\n+ a\n+ b\n- c\n");

        self::assertSame(['single' => 'juste=3, faux=-1'], $result->scoring);
        self::assertSame(3.0, $result->items[0]['p'], 'DefaultScoringS : b=3');
        self::assertSame(1.0, $result->items[1]['p'], 'Plafond P=1');
        self::assertContains('Barème par défaut : « zz=1 » non repris.', $result->warnings);
    }

    public function testScoringIsTranslated(): void
    {
        $result = (new AmcTxtImporter())->parse("**{mz=2,v=0.5,formula=\"NB-NM\",set.x=1} Q\n+{b=1,m=-1} a\n- b\n\n*{e=-1,d=1,p=0,P=3,MAX=3} Q2\n+ a\n-{m=1} b\n");

        self::assertSame('vide=0.5, formule=BONNES-MAUVAISES', $result->items[0]['s'], 'Une formule remplace tout ou rien');
        self::assertSame('juste=1, faux=-1', $result->items[0]['a'][0]['s']);
        self::assertSame('incoherent=-1, decalage=1, plancher=0, plafond=3, max=3', $result->items[1]['s']);
        self::assertArrayNotHasKey('s', $result->items[1]['a'][1]);
        self::assertContains('Question 1, barème : « toutourien=2 » remplacé par « formula="NB-NM" ».', $result->warnings);
        self::assertContains('Question 1, barème : « set.x » n\'a pas d\'équivalent dans Tickly.', $result->warnings);
        self::assertContains('Question 2, barème d\'une réponse : « m=1 » non repris.', $result->warnings);
    }

    public function testHeadersAndCommentsAreNotQuestions(): void
    {
        $result = (new AmcTxtImporter())->parse("Title: X\nPresentation: texte\nsuite\n# commentaire\n");

        self::assertSame([], $result->items);
    }

    /** Fichier AMC-TXT sans en-tête, tel qu'un enseignant le copie : voir tests/Fixtures/import. */
    public function testFileWithoutHeaderIsRead(): void
    {
        $result = (new AmcTxtImporter())->parse((string) file_get_contents(__DIR__.'/../../Fixtures/import/amc-sans-en-tete.txt'));
        $items = $result->items;

        self::assertSame(['q', 'q', 'q', 'q', 'grp', 'q', 'q', 'q'], array_column($items, 'k'));
        self::assertSame([1, 7, 12, 17, 22, 28, 34, 41], $result->lines, 'Ligne de chaque élément dans le fichier');
        self::assertSame(7, $result->questionCount());

        self::assertSame('Qu\'est-ce qu\'une personne morale ?', $items[0]['e'], 'Numéro « Q1 » et options [columns=3] retirés');
        self::assertSame('m', $items[0]['ty']);
        self::assertSame('L\'énoncé continue sur une deuxième ligne, avec « guillemets » et apostrophe’typographique.', $items[2]['e']);
        self::assertSame('u', $items[3]['ty'], 'Une seule étoile : une seule réponse');

        self::assertSame('Cas pratique', $items[4]['t'], 'Le cas pratique devient un texte commun');
        self::assertSame("Louis et sa « boîte informatique »\nLouis vient de s’installer à son compte.\nIl n'a aucun associé.", $items[4]['x']);
        self::assertTrue($items[5]['g']);
        self::assertTrue($items[6]['g']);
        self::assertSame('Quels biens sont des immeubles ?', $items[6]['e'], 'Énoncé sur la ligne qui suit les étoiles');
        self::assertFalse($items[7]['g'], 'Après « *) », les questions ne sont plus rattachées');

        self::assertCount(12, $items[7]['a'], 'Toutes les réponses sont lues, même au-delà de 10');
        self::assertSame([['line' => 50, 'message' => 'la réponse « SCOOP » est écrite deux fois dans la même question.']], $result->notes);
        self::assertContains('7 énoncé(s) commençaient par un numéro (Q1, Q2…) : il est retiré, Tickly numérote les questions lui-même.', $result->warnings);
    }

    public function testIgnoredLinesAreReportedWithTheirNumber(): void
    {
        $result = (new AmcTxtImporter())->parse("+ orpheline\n\n* Question A ?\n+ oui\n- non\n*)\nTexte perdu\n\n** Sans réponse juste\n- a\n- b\n\n* Q3\n");

        self::assertSame([
            ['line' => 1, 'message' => 'réponse placée avant toute question : elle n\'est pas reprise.'],
            ['line' => 7, 'message' => 'texte hors d\'une question, non repris : « Texte perdu ».'],
            ['line' => 9, 'message' => 'aucune réponse juste (ligne commençant par +).'],
            ['line' => 13, 'message' => 'question sans réponse proposée (lignes commençant par + ou -).'],
        ], $result->notes);
        self::assertSame('Q3', $result->items[2]['e'], 'Un énoncé réduit à son numéro est gardé');
    }
}
