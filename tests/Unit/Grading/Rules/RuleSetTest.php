<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading\Rules;

use App\Grading\Rules\RuleException;
use App\Grading\Rules\RuleSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Syntaxe d'un barème (§ 2) et contrôle à la saisie (§ 7).
 */
final class RuleSetTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'vide' => ['', ''];
        yield 'espaces' => ['   ', ''];
        yield 'ordre du tableau' => ['plafond=2, faux=-1,juste=1', 'juste=1, faux=-1, plafond=2'];
        yield 'espaces ignorés' => ['  juste =  2 / CASES ,faux= 0 ', 'juste=2 / CASES, faux=0'];
        yield 'virgule entre parenthèses' => ['plafond=max(1, POINTS/2), juste=1', 'juste=1, plafond=max(1, POINTS/2)'];
        yield 'la dernière l\'emporte' => ['juste=1, juste=3', 'juste=3'];
        yield 'formule avec comparaison' => ['formule=BONNES==2 ? 1 : 0', 'formule=BONNES==2 ? 1 : 0'];
        yield 'toutes les clés' => [
            'max=4, plafond=3, plancher=-1, decalage=0.5, formule=1, parerreur=1, vide=0, incoherent=-1, faux=0, juste=1',
            'juste=1, faux=0, vide=0, incoherent=-1, parerreur=1, formule=1, decalage=0.5, plancher=-1, plafond=3, max=4',
        ];
    }

    #[DataProvider('texts')]
    public function testParseAndText(string $text, string $expected): void
    {
        self::assertSame($expected, RuleSet::parse($text)->toText());
    }

    public function testGetAndKeys(): void
    {
        $rules = RuleSet::parse('vide=0.5, toutourien=POINTS');

        self::assertSame('POINTS', $rules->get(RuleSet::ALL_OR_NOTHING));
        self::assertNull($rules->get(RuleSet::CORRECT));
        self::assertSame([RuleSet::BLANK, RuleSet::ALL_OR_NOTHING], $rules->keys());
        self::assertSame(RuleSet::ALL_OR_NOTHING, $rules->method());
    }

    public function testAnswerRules(): void
    {
        self::assertSame('points=1', RuleSet::parse('points=1', true)->toText());
        self::assertSame('juste=2, faux=-1', RuleSet::parse('faux=-1, juste=2', true)->toText());
    }

    /**
     * @return iterable<string, array{string, bool, bool|null, list<string>}>
     */
    public static function problemCases(): iterable
    {
        yield 'bon barème' => ['juste=2, faux=-0.5', false, null, []];
        yield 'vide' => ['', false, null, []];
        yield 'réglage inconnu' => ['bonus=1', false, null, ['Réglage inconnu : « bonus ».']];
        yield 'clé en majuscules' => ['Juste=1', false, null, ['Réglage inconnu : « Juste ».']];
        yield 'valeur manquante' => ['juste=', false, null, ['Valeur manquante pour « juste ».']];
        yield 'sans égal' => ['juste', false, null, ['Réglage sans « = » : « juste ».']];
        yield 'virgule en trop' => ['juste=1,', false, null, ['Réglage vide : une virgule est en trop.']];
        yield 'virgule décimale' => ['juste=0,5', false, null, ['Réglage sans « = » : « 5 ».']];
        yield 'deux méthodes' => ['toutourien=2, retrait=1', false, null, ['Deux méthodes dans le même barème : « toutourien » et « retrait ».']];
        yield 'expression illisible' => ['formule=BONNES+', false, null, ['Expression illisible pour « formule » : l\'expression est incomplète.']];
        yield 'variable inconnue' => ['plafond=NB', false, null, ['Variable inconnue pour « plafond » : « NB ».']];
        yield 'division par zéro d\'exemple' => ['formule=1/(BONNES-1)', false, null, []];
        yield 'plusieurs problèmes' => ['bonus=1, juste=, vide=(1', false, null, [
            'Réglage inconnu : « bonus ».',
            'Valeur manquante pour « juste ».',
            'Expression illisible pour « vide » : « ) » attendu en fin d\'expression.',
        ]];
        yield 'trop long' => ['juste='.str_repeat('1', 500), false, null, ['Le barème dépasse 500 caractères.']];
        yield 'réponse : points' => ['points=1', true, true, []];
        yield 'réponse : juste et faux' => ['juste=1, faux=-1', true, false, []];
        yield 'réponse : clé de question' => ['vide=1', true, null, ['Réglage « vide » impossible pour une réponse.']];
        yield 'réponse : points hors réponse unique' => ['points=1', true, false, ['« points » ne s\'emploie que pour une question à réponse unique : utilisez « juste » et « faux ».']];
        yield 'réponse : juste sur réponse unique' => ['juste=1', true, true, ['« juste » ne s\'emploie pas pour une réponse de question à réponse unique : utilisez « points ».']];
        yield 'réponse : type inconnu' => ['points=1, juste=1', true, null, []];
        yield 'question : points' => ['points=1', false, null, ['Réglage inconnu : « points ».']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('problemCases')]
    public function testProblems(string $text, bool $answer, ?bool $single, array $expected): void
    {
        self::assertSame($expected, RuleSet::problems($text, $answer, $single));
    }

    public function testParseReportsEveryProblem(): void
    {
        try {
            RuleSet::parse('bonus=1, juste=');
            self::fail('Exception attendue.');
        } catch (RuleException $e) {
            self::assertSame(['Réglage inconnu : « bonus ».', 'Valeur manquante pour « juste ».'], $e->problems);
            self::assertSame('Réglage inconnu : « bonus ». Valeur manquante pour « juste ».', $e->getMessage());
        }
    }

    public function testInherit(): void
    {
        $rules = RuleSet::inherit([RuleSet::parse('toutourien=2, vide=1'), RuleSet::empty(), RuleSet::parse('juste=1')]);

        self::assertSame('juste=1, vide=1', $rules->toText());
        self::assertNull($rules->method());
    }
}
