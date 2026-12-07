<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading\Rules;

use App\Grading\Rules\Outcome;
use App\Grading\Rules\QuestionRules;
use App\Grading\Rules\QuestionScorer;
use App\Grading\Rules\RuleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Calcul des points d'une question : exemples du § 9 de la spécification et cas voisins.
 */
final class QuestionScorerTest extends TestCase
{
    private const array LETTERS = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3];

    /**
     * Plusieurs réponses A, B, C, D ; justes : A et C ; points 2 (§ 9).
     *
     * @return iterable<string, array{string, string, float, string}>
     */
    public static function multipleExamples(): iterable
    {
        yield 'barème vide' => ['', 'A, C', 4.0, Outcome::NORMAL];
        yield 'prorata' => ['juste=2/CASES, faux=0', 'A, B', 1.0, Outcome::NORMAL];
        yield 'tout ou rien juste' => ['toutourien=2', 'A, C', 2.0, Outcome::NORMAL];
        yield 'tout ou rien incomplet' => ['toutourien=2', 'A', 0.0, Outcome::NORMAL];
        yield 'retrait borné' => ['retrait=2', 'A, B, D', 0.0, Outcome::CLIPPED];
        yield 'retrait avec plancher' => ['retrait=2, plancher=-1', 'A, B, D', -1.0, Outcome::NORMAL];
        yield 'retrait par erreur' => ['retrait=3, parerreur=0.5', 'A', 2.5, Outcome::NORMAL];
        yield 'plafond' => ['juste=1, faux=-1, plafond=2', 'A, C', 2.0, Outcome::CLIPPED];
        yield 'formule' => ['formule=BONNES-MAUVAISES', 'A, B, C', 1.0, Outcome::NORMAL];
        yield 'formule avec POINTS' => ['formule=BONNES/ATTENDUES*POINTS', 'A', 1.0, Outcome::NORMAL];
        yield 'vide' => ['toutourien=2, vide=0.5', '', 0.5, Outcome::BLANK];
        yield 'décalage et plancher sans effet' => ['juste=1, decalage=-2, plancher=0', 'A, B', 0.0, Outcome::NORMAL];
        yield 'division par zéro' => ['formule=1/(BONNES-1)', 'A', 0.0, Outcome::ERROR];
        // Cas voisins.
        yield 'vide sans décalage ni plancher' => ['vide=-1, decalage=5, plancher=0', '', -1.0, Outcome::BLANK];
        yield 'plancher qui relève' => ['juste=1, faux=-1, plancher=0', 'B, D', 0.0, Outcome::CLIPPED];
        yield 'plancher au-dessus du plafond' => ['juste=1, plancher=3, plafond=2', 'A', 2.0, Outcome::CLIPPED];
        yield 'formule avec plafond en expression' => ['formule=BONNES*3, plafond=max(1, POINTS/2)', 'A, C', 1.0, Outcome::CLIPPED];
        yield 'arrondi à 4 décimales' => ['juste=0.1, faux=0.1', 'A', 0.4, Outcome::NORMAL];
        yield 'pas de -0' => ['formule=-0', 'A', 0.0, Outcome::NORMAL];
        yield 'variables' => ['formule=CASES*1000+ATTENDUES*100+COCHEES*10+OUBLIEES+UNIQUE', 'A, B', 4221.0, Outcome::NORMAL];
        yield 'erreurs' => ['formule=ERREURS', 'B, C, D', 3.0, Outcome::NORMAL];
        yield 'pas de plancher hors retrait' => ['juste=1, faux=-2', 'B, D', -8.0, Outcome::NORMAL];
        yield 'règle simple retrait' => ['retrait=POINTS', 'A, C', 2.0, Outcome::NORMAL];
        yield 'règle simple prorata' => ['juste=POINTS/CASES, faux=0', 'A, C, D', 1.5, Outcome::NORMAL];
    }

    #[DataProvider('multipleExamples')]
    public function testMultiple(string $rules, string $ticked, float $points, string $reason): void
    {
        $outcome = (new QuestionScorer())->score(self::multiple([$rules]), self::boxes($ticked));

        self::assertSame($points, $outcome->points);
        self::assertSame($reason, $outcome->reason);
        self::assertSame(Outcome::ERROR === $reason ? 'Division par zéro.' : null, $outcome->error);
    }

    /**
     * Réponse unique A, B, C ; juste : B (§ 9).
     *
     * @return iterable<string, array{string, list<string>, string, float, string}>
     */
    public static function singleExamples(): iterable
    {
        yield 'juste' => ['juste=2, faux=-0.5', [], 'B', 2.0, Outcome::NORMAL];
        yield 'faux' => ['juste=2, faux=-0.5', [], 'A', -0.5, Outcome::NORMAL];
        yield 'incohérent' => ['juste=2, faux=-0.5, incoherent=-1', [], 'A, B', -1.0, Outcome::INCOHERENT];
        yield 'points de réponse' => ['juste=2', ['', '', 'points=1'], 'C', 1.0, Outcome::NORMAL];
        yield 'tout ou rien' => ['toutourien=3', [], 'B', 3.0, Outcome::NORMAL];
        // Cas voisins.
        yield 'barème vide, juste' => ['', [], 'B', 1.0, Outcome::NORMAL];
        yield 'barème vide, faux' => ['', [], 'C', 0.0, Outcome::NORMAL];
        yield 'aucune case' => ['vide=0.25', [], '', 0.25, Outcome::BLANK];
        yield 'incohérent sans plancher' => ['incoherent=-3, plancher=0', [], 'A, C', -3.0, Outcome::INCOHERENT];
        yield 'tout ou rien, faux' => ['toutourien=3, faux=-1', [], 'A', -1.0, Outcome::NORMAL];
        yield 'retrait, juste' => ['retrait=2', [], 'B', 2.0, Outcome::NORMAL];
        yield 'retrait, faux, plancher 0' => ['retrait=2, faux=-1', [], 'A', 0.0, Outcome::CLIPPED];
        yield 'formule' => ['formule=UNIQUE*10+BONNES', [], 'B', 11.0, Outcome::NORMAL];
        yield 'points de réponse sur la bonne' => ['juste=2', ['', 'points=5', ''], 'B', 5.0, Outcome::NORMAL];
        yield 'points ignorés hors méthode par case' => ['toutourien=3', ['', '', 'points=1'], 'C', 0.0, Outcome::NORMAL];
        yield 'décalage' => ['juste=2, decalage=1', [], 'B', 3.0, Outcome::NORMAL];
    }

    /**
     * @param list<string> $answerRules
     */
    #[DataProvider('singleExamples')]
    public function testSingle(string $rules, array $answerRules, string $ticked, float $points, string $reason): void
    {
        $outcome = (new QuestionScorer())->score(self::single([$rules], $answerRules), self::boxes($ticked));

        self::assertSame($points, $outcome->points);
        self::assertSame($reason, $outcome->reason);
    }

    public function testAnswerRulesOverrideQuestionPerBox(): void
    {
        // A juste cochée : 3 ; B fausse cochée : -2 ; C juste oubliée : faux de la question 0 ; D fausse vide : 1.
        $q = self::multiple(['juste=1, faux=0'], ['juste=3', 'faux=-2', '', '']);

        self::assertSame(2.0, (new QuestionScorer())->score($q, [0, 1])->points);
    }

    public function testAnswerRulesHaveNoEffectWithAnotherMethod(): void
    {
        $q = self::multiple(['toutourien=2'], ['juste=10', '', '', '']);

        self::assertSame(2.0, (new QuestionScorer())->score($q, [0, 2])->points);
    }

    public function testTickedBoxesAreCleanedUp(): void
    {
        $outcome = (new QuestionScorer())->score(self::multiple(['toutourien=2']), [2, 0, 0, 7, -1]);

        self::assertSame(2.0, $outcome->points);
    }

    public function testOutOfRangeOnlyIsBlank(): void
    {
        $outcome = (new QuestionScorer())->score(self::single(['vide=0.5']), [3]);

        self::assertSame(Outcome::BLANK, $outcome->reason);
    }

    public function testUnreadableRulesThrow(): void
    {
        $this->expectException(RuleException::class);
        $this->expectExceptionMessage('Réglage inconnu : « bonus ».');
        (new QuestionScorer())->score(self::multiple(['bonus=1']), [0]);
    }

    public function testPointsOnMultipleQuestionThrows(): void
    {
        $this->expectException(RuleException::class);
        (new QuestionScorer())->score(self::multiple([''], ['points=1', '', '', '']), [0]);
    }

    public function testAnswerRulesMustMatchAnswers(): void
    {
        $this->expectException(RuleException::class);
        (new QuestionScorer())->score(self::multiple([''], ['juste=1']), [0]);
    }

    /**
     * Héritage (§ 9) : plusieurs réponses, A et C justes, points 2.
     *
     * @return iterable<string, array{list<string>, string}>
     */
    public static function inheritance(): iterable
    {
        yield 'par case remplace tout ou rien' => [['toutourien=2', 'juste=1, faux=-1'], 'juste=1, faux=-1'];
        yield 'retrait garde juste et faux' => [['juste=2/CASES, faux=0', 'retrait=3'], 'juste=2/CASES, faux=0, retrait=3'];
        yield 'vide ne change pas la méthode' => [['retrait=2, plancher=-1', 'vide=1'], 'vide=1, retrait=2, plancher=-1'];
        // Cas voisins.
        yield 'niveaux vides ignorés' => [['', 'toutourien=2', '  ', ''], 'toutourien=2'];
        yield 'aucun niveau' => [[], ''];
        yield 'la clé la plus précise gagne' => [['juste=1, vide=0', 'vide=0.5', 'vide=1'], 'juste=1, vide=1'];
        yield 'une méthode remplace une autre' => [['retrait=2, parerreur=0.5', 'formule=BONNES'], 'parerreur=0.5, formule=BONNES'];
        yield 'faux seul efface la méthode' => [['formule=1, juste=2', 'faux=-1'], 'juste=2, faux=-1'];
        yield 'règle simple puis épreuve, section, question' => [
            ['juste=POINTS, faux=-0.5', 'incoherent=-1', 'toutourien=3', 'plafond=2'],
            'juste=POINTS, faux=-0.5, incoherent=-1, toutourien=3, plafond=2',
        ];
    }

    /**
     * @param list<string> $levels
     */
    #[DataProvider('inheritance')]
    public function testEffective(array $levels, string $expected): void
    {
        self::assertSame($expected, (new QuestionScorer())->effective(self::multiple($levels))->toText());
    }

    public function testInheritedMethodChangesScore(): void
    {
        // Méthode « retrait » : juste et faux sont sans effet ; 3 - 1 erreur.
        $q = self::multiple(['juste=2/CASES, faux=0', 'retrait=3']);

        self::assertSame(2.0, (new QuestionScorer())->score($q, [0])->points);
    }

    public function testTwoMethodsInOneLevel(): void
    {
        $this->expectException(RuleException::class);
        $this->expectExceptionMessage('Deux méthodes dans le même barème : « retrait » et « formule ».');
        (new QuestionScorer())->effective(self::multiple(['toutourien=2', 'retrait=1, formule=1']));
    }

    /**
     * @return iterable<string, array{QuestionRules, float}>
     */
    public static function maxima(): iterable
    {
        yield 'par case sur 4 cases (§ 9)' => [self::multiple(['juste=1, faux=-1']), 4.0];
        yield 'max déclaré (§ 9)' => [self::multiple(['toutourien=2, max=3']), 3.0];
        yield 'sans réponse juste (§ 9)' => [new QuestionRules(true, [false, false, false], ['toutourien=2, vide=2']), 2.0];
        yield 'max en expression, copie parfaite' => [self::multiple(['max=BONNES*10+MAUVAISES']), 20.0];
        yield 'max avec POINTS' => [self::multiple(['max=POINTS*2']), 4.0];
        yield 'retrait' => [self::multiple(['retrait=POINTS']), 2.0];
        yield 'formule' => [self::multiple(['formule=BONNES/ATTENDUES*POINTS']), 2.0];
        yield 'plafond' => [self::multiple(['juste=1, plafond=3']), 3.0];
        yield 'unique' => [self::single(['juste=2, faux=-0.5']), 2.0];
        yield 'unique, meilleure case' => [self::single(['juste=2'], ['points=5', '', '']), 5.0];
        yield 'unique, max déclaré' => [self::single(['max=BONNES+UNIQUE']), 2.0];
        yield 'unique sans réponse' => [new QuestionRules(false, [], ['vide=1']), 1.0];
        yield 'unique sans réponse juste' => [new QuestionRules(false, [false, false], ['faux=-1']), -1.0];
        yield 'arrondi' => [self::multiple(['juste=1/3']), 1.3333];
    }

    #[DataProvider('maxima')]
    public function testMax(QuestionRules $q, float $expected): void
    {
        self::assertSame($expected, (new QuestionScorer())->max($q));
    }

    public function testMaxThatCannotBeComputed(): void
    {
        $this->expectException(RuleException::class);
        $this->expectExceptionMessage('Division par zéro.');
        (new QuestionScorer())->max(self::multiple(['formule=1/(BONNES-2)']));
    }

    /**
     * @param list<string> $levels
     * @param list<string> $answerRules
     */
    private static function multiple(array $levels, array $answerRules = []): QuestionRules
    {
        return new QuestionRules(true, [true, false, true, false], $levels, $answerRules, 2.0);
    }

    /**
     * @param list<string> $levels
     * @param list<string> $answerRules
     */
    private static function single(array $levels, array $answerRules = []): QuestionRules
    {
        return new QuestionRules(false, [false, true, false], $levels, $answerRules, 2.0);
    }

    /**
     * @return list<int>
     */
    private static function boxes(string $letters): array
    {
        if ('' === trim($letters)) {
            return [];
        }

        return array_map(static fn (string $letter): int => self::LETTERS[trim($letter)], explode(',', $letters));
    }
}
