<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading\Rules;

use App\Grading\Rules\Formula;
use App\Grading\Rules\RuleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Grammaire des expressions du barème (spécification, § 5.1).
 */
final class FormulaTest extends TestCase
{
    private const array VARIABLES = ['A' => 2.0, 'B' => 3.0, 'Z' => 0.0, 'BONNES' => 1.0];

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function values(): iterable
    {
        yield 'entier' => ['2', 2.0];
        yield 'décimal' => ['0.5', 0.5];
        yield 'décimal sans zéro' => ['.5', 0.5];
        yield 'espaces' => ['  1 +  2 ', 3.0];
        yield 'variable' => ['A', 2.0];
        yield 'produit avant somme' => ['1 + 2 * 3', 7.0];
        yield 'parenthèses' => ['(1 + 2) * 3', 9.0];
        yield 'soustraction à gauche' => ['10 - 4 - 3', 3.0];
        yield 'division à gauche' => ['16 / 4 / 2', 2.0];
        yield 'reste' => ['7 % 3', 1.0];
        yield 'reste décimal' => ['5.5 % 2', 1.5];
        yield 'puissance' => ['2 ^ 3', 8.0];
        yield 'puissance à droite' => ['2 ^ 3 ^ 2', 512.0];
        yield 'puissance avant produit' => ['3 * 2 ^ 2', 12.0];
        yield 'moins unaire après puissance' => ['-2 ^ 2', -4.0];
        yield 'exposant négatif' => ['2 ^ -1', 0.5];
        yield 'moins unaire' => ['-A + 5', 3.0];
        yield 'double moins' => ['- -A', 2.0];
        yield 'plus unaire' => ['+A', 2.0];
        yield 'non' => ['!Z', 1.0];
        yield 'non vrai' => ['!A', 0.0];
        yield 'égal' => ['A == 2', 1.0];
        yield 'différent' => ['A != 2', 0.0];
        yield 'inférieur' => ['A < B', 1.0];
        yield 'inférieur ou égal' => ['A <= 2', 1.0];
        yield 'supérieur' => ['A > B', 0.0];
        yield 'supérieur ou égal' => ['B >= 3', 1.0];
        yield 'comparaison après somme' => ['1 + 1 == A', 1.0];
        yield 'et' => ['A && Z', 0.0];
        yield 'ou' => ['Z || B', 1.0];
        yield 'et avant ou' => ['1 || 0 && 0', 1.0];
        yield 'conditionnelle vraie' => ['A > 1 ? 10 : 20', 10.0];
        yield 'conditionnelle fausse' => ['Z ? 10 : 20', 20.0];
        yield 'conditionnelle à droite' => ['Z ? 1 : A == 2 ? 2 : 3', 2.0];
        yield 'conditionnelle dans la branche' => ['A ? Z ? 1 : 2 : 3', 2.0];
        yield 'branche non calculée' => ['Z ? 1 / Z : 5', 5.0];
        yield 'ou court-circuit' => ['1 || 1 / Z', 1.0];
        yield 'et court-circuit' => ['Z && 1 / Z', 0.0];
        yield 'min' => ['min(3, A, 5)', 2.0];
        yield 'max' => ['max(1, B / 2)', 1.5];
        yield 'max un argument' => ['max(4)', 4.0];
        yield 'abs' => ['abs(1 - B)', 2.0];
        yield 'ent' => ['ent(2.7)', 2.0];
        yield 'ent négatif' => ['ent(-2.5)', -3.0];
        yield 'arrondi' => ['arrondi(2.4)', 2.0];
        yield 'arrondi demi' => ['arrondi(2.5)', 3.0];
        yield 'arrondi demi négatif' => ['arrondi(-2.5)', -3.0];
        yield 'fonctions imbriquées' => ['max(0, min(A, B) - 3)', 0.0];
        yield 'conditionnelle en argument' => ['max(A ? 1 : 2, 0)', 1.0];
    }

    #[DataProvider('values')]
    public function testEvaluate(string $expression, float $expected): void
    {
        self::assertEqualsWithDelta($expected, Formula::evaluate($expression, self::VARIABLES), 1e-12);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errors(): iterable
    {
        yield 'division par zéro' => ['1 / Z', 'Division par zéro.'];
        yield 'reste par zéro' => ['3 % (A - 2)', 'Division par zéro.'];
        yield 'zéro puissance négative' => ['Z ^ -1', 'Division par zéro.'];
        yield 'variable inconnue' => ['A + X', 'Variable inconnue : « X ».'];
        yield 'variable en minuscules' => ['bonnes', 'Variable inconnue : « bonnes ».'];
        yield 'vide' => ['  ', 'Expression illisible : expression vide.'];
        yield 'incomplète' => ['1 +', 'Expression illisible : l\'expression est incomplète.'];
        yield 'parenthèse en trop' => ['(1 + 2))', 'Expression illisible : « ) » inattendu en position 8.'];
        yield 'parenthèse manquante' => ['(1 + 2', 'Expression illisible : « ) » attendu en fin d\'expression.'];
        yield 'virgule décimale' => ['0,5', 'Expression illisible : « , » inattendu en position 2.'];
        yield 'caractère' => ['2 $ 3', 'Expression illisible : caractère « $ » inattendu en position 3.'];
        yield 'notation scientifique' => ['1e3', 'Expression illisible : « e3 » inattendu en position 2.'];
        yield 'fonction inconnue' => ['racine(4)', 'Expression illisible : fonction inconnue « racine ».'];
        yield 'abs à deux arguments' => ['abs(1, 2)', 'Expression illisible : « abs » prend un seul argument.'];
        yield 'min sans argument' => ['min()', 'Expression illisible : « ) » inattendu en position 5.'];
        yield 'comparaisons enchaînées' => ['1 < A < 3', 'Expression illisible : comparaisons enchaînées, utilisez « && ».'];
        yield 'conditionnelle incomplète' => ['A ? 1', 'Expression illisible : « : » attendu en fin d\'expression.'];
        yield 'deux nombres' => ['1 2', 'Expression illisible : « 2 » inattendu en position 3.'];
        yield 'affectation' => ['A = 2', 'Expression illisible : caractère « = » inattendu en position 3.'];
    }

    #[DataProvider('errors')]
    public function testErrors(string $expression, string $message): void
    {
        $this->expectException(RuleException::class);
        $this->expectExceptionMessage($message);
        Formula::evaluate($expression, self::VARIABLES);
    }

    public function testUnknownVariableInUnusedBranchIsStillAnError(): void
    {
        $this->expectExceptionMessage('Variable inconnue : « X ».');
        Formula::evaluate('1 ? 1 : X', self::VARIABLES);
    }

    public function testMessagesNameTheSetting(): void
    {
        try {
            Formula::compile('1 +', ['A'], 'formule');
            self::fail('Exception attendue.');
        } catch (RuleException $e) {
            self::assertSame('Expression illisible pour « formule » : l\'expression est incomplète.', $e->getMessage());
        }
        $this->expectExceptionMessage('Variable inconnue pour « juste » : « X ».');
        Formula::compile('X', ['A'], 'juste');
    }

    public function testCompiledFormulaIsReusable(): void
    {
        $formula = Formula::compile('A * 2', ['A']);
        self::assertSame(4.0, $formula(['A' => 2.0]));
        self::assertSame(-6.0, $formula(['A' => -3.0]));
    }
}
