<?php

declare(strict_types=1);

namespace App\Tests\Unit\Grading\Amc;

use App\Grading\Amc\AmcQuestion;
use App\Grading\Amc\AmcScore;
use App\Grading\Amc\AmcScorer;
use App\Grading\Amc\Directives;
use App\Grading\Amc\Expression;
use App\Grading\Amc\ScoringException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Exemples de la documentation d'AMC (« Barème ») et cas tirés de AMC::Scoring.
 */
final class AmcScorerTest extends TestCase
{
    /**
     * @param list<bool>   $correct
     * @param list<bool>   $ticked
     * @param list<string> $answers
     */
    private static function score(bool $multiple, array $correct, array $ticked, string $strategy, array $answers = []): AmcScore
    {
        return (new AmcScorer())->score(new AmcQuestion($multiple, $correct, $answers, [$strategy]), $ticked);
    }

    public function testSimpleQuestionFromTheDocumentation(): void
    {
        // b=2,m=-0.5 : 2 si juste, -0,5 si faux
        self::assertEquals(new AmcScore(2.0), self::score(false, [false, true, false], [false, true, false], 'b=2,m=-0.5'));
        self::assertEquals(new AmcScore(-0.5), self::score(false, [false, true, false], [true, false, false], 'b=2,m=-0.5'));
        self::assertEquals(new AmcScore(0.0, AmcScore::BLANK), self::score(false, [false, true, false], [false, false, false], 'b=2,m=-0.5'));
        self::assertEquals(new AmcScore(-1.0, AmcScore::INCOHERENT), self::score(false, [false, true, false], [true, true, false], 'b=2,m=-0.5,e=-1'));
    }

    public function testMultipleQuestionsFromTheDocumentation(): void
    {
        // Deux justes, deux fausses, b=2,m=-0.5, deux cases mal traitées : 2+2-0,5-0,5 = 3 sur 8
        $question = new AmcQuestion(true, [true, true, false, false], [], ['b=2,m=-0.5']);
        self::assertSame(3.0, (new AmcScorer())->score($question, [true, false, true, false])->points);
        self::assertSame(8.0, (new AmcScorer())->max($question));

        // Avec un barème par réponse : Olive b=1, Enemy m=0 → 2+1-0,5+0 = 2,5 sur 7
        $question = new AmcQuestion(true, [true, true, false, false], ['', 'b=1', '', 'm=0'], ['b=2,m=-0.5']);
        self::assertSame(2.5, (new AmcScorer())->score($question, [true, true, true, true])->points);
        self::assertSame(7.0, (new AmcScorer())->max($question));
    }

    public function testPlainValueOnASimpleAnswer(): void
    {
        self::assertSame(-2.0, self::score(false, [true, false], [false, true], 'b=1', ['', '-2'])->points);
    }

    /** @return iterable<string, array{string, list<bool>, float, string}> */
    public static function multipleStrategies(): iterable
    {
        // 4 cases, A et C justes
        yield 'haut=3, tout juste' => ['haut=3', [true, false, true, false], 3.0, AmcScore::NORMAL];
        yield 'haut=3, une case fausse' => ['haut=3', [true, false, false, false], 2.0, AmcScore::NORMAL];
        yield 'haut=1, deux cases fausses : plancher' => ['haut=1', [true, true, false, false], 0.0, AmcScore::FLOOR];
        yield 'mz=2, tout juste' => ['mz=2', [true, false, true, false], 2.0, AmcScore::NORMAL];
        yield 'mz=2, une case fausse' => ['mz=2', [true, true, true, false], 0.0, AmcScore::FLOOR];
        yield 'mz=2,p=-1, une case fausse' => ['mz=2,p=-1', [true, true, true, false], -1.0, AmcScore::FLOOR];
        yield 'décalage d' => ['b=1,m=-1,d=-2', [true, false, true, false], 2.0, AmcScore::NORMAL];
        yield 'plafond P' => ['b=1,P=3', [true, false, true, false], 3.0, AmcScore::FLOOR];
        yield 'formule' => ['formula="max(0,NBC-NMC)"', [true, true, true, false], 1.0, AmcScore::NORMAL];
        yield 'formule sans guillemets' => ['formula=max(0,NBC-NMC)', [true, false, true, false], 2.0, AmcScore::NORMAL];
        yield 'formule avec test' => ['formula=NMC==0 ? NBC/NB : 0', [true, false, false, false], 0.5, AmcScore::NORMAL];
        yield 'aucune case : v' => ['v=-1', [false, false, false, false], -1.0, AmcScore::BLANK];
        yield 'INVALID : e' => ['set.INVALID=NBC>1,e=-2', [true, false, true, false], -2.0, AmcScore::INCOHERENT];
        yield 'variable par défaut' => ['default.K=2,b=K,m=-K', [true, true, true, false], 4.0, AmcScore::NORMAL];
    }

    /** @param list<bool> $ticked */
    #[DataProvider('multipleStrategies')]
    public function testMultipleStrategies(string $strategy, array $ticked, float $expected, string $why): void
    {
        self::assertEquals(new AmcScore($expected, $why), self::score(true, [true, false, true, false], $ticked, $strategy));
    }

    public function testRequiredVariableMakesTheAnswerIncoherent(): void
    {
        $question = new AmcQuestion(false, [true, false, false], ['set.CONF=1', '', ''], ['requires.CONF=1,e=-1']);
        self::assertSame(-1.0, (new AmcScorer())->score($question, [false, true, false])->points);
        self::assertSame(1.0, (new AmcScorer())->score($question, [true, false, false])->points);
    }

    public function testForcedScore(): void
    {
        // Cocher la réponse D (fausse) impose -3 à toute la question
        self::assertEquals(new AmcScore(-3.0, AmcScore::FORCED), self::score(true, [true, false, true, false], [true, false, true, true], 'b=1', ['', '', '', 'mforce=-3']));
    }

    public function testAutoGivesTheAnswerNumber(): void
    {
        // Question indicative : la réponse cochée vaut son numéro (auto=0 → A=0, B=1…)
        self::assertSame(2.0, self::score(false, [true, false, false, false], [false, false, true, false], 'auto=0')->points);
    }

    public function testSetGlobalCarriesToTheNextQuestions(): void
    {
        $scorer = new AmcScorer();
        $scorer->score(new AmcQuestion(false, [true, false], ['setglobal.BONUS=1', ''], []), [true, false]);
        self::assertSame(3.0, $scorer->score(new AmcQuestion(false, [true, false], [], ['b=2+BONUS']), [true, false])->points);
    }

    public function testMoreSpecificLevelReplacesTheMethod(): void
    {
        // L'épreuve dit « tout ou rien », la question « un point par case fausse » : haut l'emporte, mz est effacé
        $question = new AmcQuestion(true, [true, false, true, false], [], ['mz=2', 'haut=2']);
        self::assertSame(1.0, (new AmcScorer())->score($question, [true, false, false, false])->points);
    }

    public function testMaxDirective(): void
    {
        self::assertSame(3.0, (new AmcScorer())->max(new AmcQuestion(false, [true, false], [], ['b=4,MAX=3'])));
    }

    public function testExpressionFollowsPerlPrecedence(): void
    {
        $none = static fn (string $name): ?float => null;
        self::assertSame(-4.0, Expression::evaluate('-2**2', $none));
        self::assertSame(7.0, Expression::evaluate('1+2*3', $none));
        self::assertSame(2.0, Expression::evaluate('1 ? 2 : 3', $none));
        self::assertSame(1.0, Expression::evaluate('7 % 3', $none));
        self::assertSame(2.0, Expression::evaluate('int(2.7)', $none));
    }

    public function testExpressionRejectsCode(): void
    {
        $this->expectException(ScoringException::class);
        Expression::evaluate('system("ls")', static fn (string $name): float => 0.0);
    }

    public function testCheckReportsProblems(): void
    {
        self::assertSame([], Directives::check('b=2,m=-0.5,formula="max(0,NBC-NMC)",set.X=1'));
        self::assertSame(['Réglage « bb » inconnu.'], Directives::check('bb=2'));
        self::assertCount(1, Directives::check('b=2*'));
        self::assertCount(1, Directives::check('formula="max(0'));
        self::assertCount(1, Directives::check('SUF=12'));
    }
}
