<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading\Rules;

use App\Grading\Rules\FinalMark;
use App\Grading\Rules\RuleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Note finale (§ 10).
 */
final class FinalMarkTest extends TestCase
{
    /**
     * @return iterable<string, array{FinalMark, float, float, float}>
     */
    public static function marks(): iterable
    {
        yield 'par défaut, exact' => [new FinalMark(), 13.0, 20.0, 13.0];
        yield 'au quart de point' => [new FinalMark(), 7.3, 20.0, 7.25];
        yield 'mise à l\'échelle' => [new FinalMark(), 17.0, 30.0, 11.25];
        yield 'demi vers le haut' => [new FinalMark(), 10.125, 20.0, 10.25];
        yield 'à l\'inférieur' => [new FinalMark(rounding: 'i'), 17.0, 30.0, 11.25];
        yield 'au supérieur' => [new FinalMark(rounding: 's'), 17.0, 30.0, 11.5];
        yield 'au supérieur, valeur exacte' => [new FinalMark(rounding: 's'), 10.0, 20.0, 10.0];
        yield 'à l\'inférieur, flottants' => [new FinalMark(max: 0.0, step: 0.1, rounding: 'i'), 0.3, 1.0, 0.3];
        yield 'sur 20 au demi-point' => [new FinalMark(step: 0.5), 13.3, 20.0, 13.5];
        yield 'total des points' => [new FinalMark(max: 0.0, step: 0.01), 3.14159, 10.0, 3.14];
        yield 'total des points au-delà du maximum' => [new FinalMark(max: 0.0, step: 0.01), 12.0, 10.0, 12.0];
        yield 'note de départ' => [new FinalMark(start: 5.0), 17.0, 30.0, 13.5];
        yield 'note de départ, copie à 0' => [new FinalMark(start: 5.0), 0.0, 30.0, 5.0];
        yield 'plafond' => [new FinalMark(), 25.0, 20.0, 20.0];
        yield 'sans plafond' => [new FinalMark(ceiling: false), 25.0, 20.0, 25.0];
        yield 'note minimale' => [new FinalMark(), -3.0, 20.0, 0.0];
        yield 'sans note minimale' => [new FinalMark(floor: null), -3.0, 20.0, -3.0];
        yield 'note minimale relevée' => [new FinalMark(floor: 2.0), 1.0, 20.0, 2.0];
        yield 'total suffisant' => [new FinalMark(sufficient: 15.0), 15.0, 20.0, 20.0];
        yield 'total suffisant dépassé' => [new FinalMark(sufficient: 15.0), 18.0, 20.0, 20.0];
        yield 'total de référence nul' => [new FinalMark(), 1.23456, 0.0, 1.23];
        yield 'total de référence négatif' => [new FinalMark(), -1.0, -2.0, -1.0];
        yield 'sur 10' => [new FinalMark(max: 10.0, step: 1.0), 7.0, 9.0, 8.0];
    }

    #[DataProvider('marks')]
    public function testMark(FinalMark $rule, float $total, float $maxPoints, float $expected): void
    {
        self::assertSame($expected, $rule->mark($total, $maxPoints));
    }

    public function testScale(): void
    {
        self::assertSame(20.0, (new FinalMark())->scale(37.0));
        self::assertSame(37.0, (new FinalMark(max: 0.0))->scale(37.0));
        self::assertSame(15.0, (new FinalMark(max: 0.0, sufficient: 15.0))->scale(37.0));
    }

    /**
     * @return iterable<string, array{list<bool>, list<float>, int, list<int>}>
     */
    public static function kept(): iterable
    {
        $empty = [false, true, true, false, true];
        $maxima = [2.0, 1.0, 3.0, 4.0, 1.0];
        yield 'aucun retrait permis' => [$empty, $maxima, 0, [0, 1, 2, 3, 4]];
        yield 'la plus forte d\'abord' => [$empty, $maxima, 1, [0, 1, 3, 4]];
        yield 'à égalité, ordre du sujet' => [$empty, $maxima, 2, [0, 3, 4]];
        yield 'plus de retraits que de vides' => [$empty, $maxima, 9, [0, 3]];
        yield 'aucune question vide' => [[false, false], [1.0, 2.0], 2, [0, 1]];
    }

    /**
     * @param list<bool>  $empty
     * @param list<float> $maxima
     * @param list<int>   $expected
     */
    #[DataProvider('kept')]
    public function testKeep(array $empty, array $maxima, int $allowEmpty, array $expected): void
    {
        self::assertSame($expected, FinalMark::keep($empty, $maxima, $allowEmpty));
    }

    public function testInvalidSettings(): void
    {
        $this->expectException(RuleException::class);
        new FinalMark(rounding: 'x');
    }
}
