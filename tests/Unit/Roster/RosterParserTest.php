<?php

declare(strict_types=1);

namespace App\Tests\Unit\Roster;

use App\Roster\RosterColumn;
use App\Roster\RosterParser;
use PHPUnit\Framework\TestCase;

final class RosterParserTest extends TestCase
{
    public function testReadsSemicolonCsvWithHeaders(): void
    {
        $roster = (new RosterParser())->parse("\xEF\xBB\xBFNuméro;Nom;Prénom\r\n22134087;Petit;Noah\r\n22134229;Roux;Rose\r\n");

        self::assertTrue($roster->isValid());
        self::assertTrue($roster->hasHeader);
        self::assertSame([RosterColumn::Number, RosterColumn::LastName, RosterColumn::FirstName], $roster->columns);
        self::assertSame(['line' => 2, 'number' => '22134087', 'lastName' => 'Petit', 'firstName' => 'Noah'], $roster->students[0]);
        self::assertCount(2, $roster->students);
    }

    public function testReadsCellsPastedFromASpreadsheet(): void
    {
        $roster = (new RosterParser())->parse("Prénom\tNom\tN° étudiant\nNoah\tPetit\t2213 4087\n");

        self::assertSame([RosterColumn::FirstName, RosterColumn::LastName, RosterColumn::Number], $roster->columns);
        self::assertSame('22134087', $roster->students[0]['number']);
    }

    public function testSplitsFullNameColumnLikePronote(): void
    {
        $roster = (new RosterParser())->parse("Élève,Classe\nDE LA FONTAINE Jean-Pierre,1G2\nDupont Marie,1G2\n\"Martin, Léa\",1G2\n");

        self::assertSame([0 => RosterColumn::FullName], $roster->columns);
        self::assertSame(['DE LA FONTAINE', 'Jean-Pierre'], [$roster->students[0]['lastName'], $roster->students[0]['firstName']]);
        self::assertSame(['Dupont', 'Marie'], [$roster->students[1]['lastName'], $roster->students[1]['firstName']]);
        self::assertSame(['Martin', 'Léa'], [$roster->students[2]['lastName'], $roster->students[2]['firstName']]);
        self::assertSame(['Aucune colonne de numéros : les copies seront rattachées aux élèves à la main.'], $roster->warnings);
    }

    public function testGuessesColumnsWithoutHeader(): void
    {
        $roster = (new RosterParser())->parse("22134087;Petit;Noah\n22134229;Roux;Rose\n");

        self::assertFalse($roster->hasHeader);
        self::assertSame([RosterColumn::Number, RosterColumn::LastName, RosterColumn::FirstName], $roster->columns);
        self::assertSame('Petit', $roster->students[0]['lastName']);
        self::assertSame(1, $roster->students[0]['line']);
    }

    public function testConvertsWindows1252(): void
    {
        $roster = (new RosterParser())->parse(mb_convert_encoding("Nom;Prénom\nLefèvre;Zoé\n", 'Windows-1252', 'UTF-8'));

        self::assertSame(['Lefèvre', 'Zoé'], [$roster->students[0]['lastName'], $roster->students[0]['firstName']]);
    }

    public function testReportsWrongAndDuplicateNumbers(): void
    {
        $roster = (new RosterParser())->parse("Numéro;Nom;Prénom\n123;Petit;Noah\n22134229;Roux;Rose\n22134229;Durand;Gabriel\n;Martin;Léa\n");

        self::assertFalse($roster->isValid());
        self::assertSame([
            'Ligne 2 : le numéro « 123 » de Noah Petit doit compter de 4 à 12 chiffres.',
            'Ligne 4 : le numéro 22134229 est déjà celui de la ligne 3.',
        ], $roster->errors);
        self::assertSame(['Un élève n\'a pas de numéro : sa copie sera rattachée à la main.'], $roster->warnings);
        self::assertSame(1, $roster->withoutNumberCount());
    }

    public function testAcceptsFourToTwelveDigitsAndWarnsOnMixedLengths(): void
    {
        $roster = (new RosterParser())->parse("Numéro;Nom;Prénom\n1234;Petit;Noah\n123456789012;Roux;Rose\n");

        self::assertTrue($roster->isValid());
        self::assertSame(['Les numéros n\'ont pas tous le même nombre de chiffres (4, 12) : une copie n\'en imprime qu\'un.'], $roster->warnings);
    }

    public function testRefusesFileWithoutNames(): void
    {
        $roster = (new RosterParser())->parse("22134087\n22134229\n");

        self::assertFalse($roster->isValid());
        self::assertStringStartsWith('Aucune colonne de noms reconnue', $roster->errors[0]);
    }

    public function testRefusesEmptyText(): void
    {
        self::assertSame(['Le fichier ne contient aucune ligne.'], (new RosterParser())->parse("  \n")->errors);
    }
}
