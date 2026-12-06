<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Format\GiftImporter;
use PHPUnit\Framework\TestCase;

final class GiftImporterTest extends TestCase
{
    private const SAMPLE = <<<'TXT'
        // Exporté de Moodle
        $CATEGORY: $course$/Physique/Thermodynamique

        ::Q1:: Quelle est l'unité SI de la pression ? {
          =Le pascal#Bravo
          ~Le joule
          ~Le watt
        }

        ::Q2:: Lesquels sont des gaz nobles ? {
          ~%50%Hélium
          ~%50%Néon
          ~%-100%Azote
        }

        La glace fond à 0 °C sous 1 bar. {T}

        Le symbole \{ s'écrit avec un antislash \: oui ? {=oui ~non}

        ::Q5:: Expliquez le premier principe. {}

        Capitale de l'Italie ? {=Rome =rome}

        Un texte d'introduction sans réponses.
        TXT;

    public function testQuestionTypesAreMapped(): void
    {
        $result = (new GiftImporter())->parse(self::SAMPLE);
        $items = $result->items;

        self::assertSame(['sec', 'q', 'q', 'q', 'q', 'q', 'q', 'grp'], array_column($items, 'k'));
        self::assertSame('Thermodynamique', $items[0]['t']);

        self::assertSame('u', $items[1]['ty']);
        self::assertSame("Quelle est l'unité SI de la pression ?", $items[1]['e']);
        self::assertSame([['t' => 'Le pascal', 'ok' => true], ['t' => 'Le joule', 'ok' => false], ['t' => 'Le watt', 'ok' => false]], $items[1]['a'], 'Retour (#…) retiré');

        self::assertSame('m', $items[2]['ty']);
        self::assertSame([true, true, false], array_column($items[2]['a'], 'ok'));

        self::assertSame([['t' => 'Vrai', 'ok' => true], ['t' => 'Faux', 'ok' => false]], $items[3]['a']);
        self::assertSame("Le symbole { s'écrit avec un antislash : oui ?", $items[4]['e'], 'Caractères échappés');

        self::assertSame('o', $items[5]['ty']);
        self::assertSame('o', $items[6]['ty'], 'Réponse courte → rédigée');
        self::assertSame('Un texte d\'introduction sans réponses.', $items[7]['x']);
    }

    public function testShortAnswersAreReported(): void
    {
        $warnings = (new GiftImporter())->parse(self::SAMPLE)->warnings;

        self::assertCount(1, $warnings);
        self::assertStringContainsString('1 question(s) sans choix à cocher', $warnings[0]);
    }

    public function testMissingWordKeepsItsPlace(): void
    {
        $items = (new GiftImporter())->parse('Le {=pascal ~joule} mesure une pression.')->items;

        self::assertSame('Le ___ mesure une pression.', $items[0]['e']);
    }
}
