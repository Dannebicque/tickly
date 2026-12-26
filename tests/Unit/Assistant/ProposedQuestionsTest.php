<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant;

use App\Assistant\ProposedQuestions;
use App\Entity\Exam;
use App\Entity\QuestionProposal;
use App\Entity\User;
use App\Exam\SubjectMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProposedQuestionsTest extends TestCase
{
    private const array GOOD = ['enonce' => 'Capitale de la France ?', 'type' => 'reponse_unique', 'reponses' => [['texte' => 'Paris', 'juste' => true], ['texte' => 'Lyon', 'juste' => false]]];

    public function testQuestionsBecomeSubjectItems(): void
    {
        $result = $this->read([
            ['section' => 'Géographie'] + self::GOOD,
            ['section' => 'Géographie', 'texte_commun' => 'Une carte.', 'points' => 2, 'reponses_dans_l_ordre' => true] + self::GOOD,
            ['section' => 'Géographie', 'texte_commun' => 'Une carte.', 'enonce' => 'Décrivez $\frac{1}{2}$.', 'type' => 'redigee', 'lignes' => 8],
        ]);

        self::assertSame([], $result['errors']);
        self::assertSame(['sec', 'q', 'grp', 'q', 'q'], array_column($result['items'], 'k'));
        self::assertSame([false, true, true], array_column($result['items'], 'g'));
        self::assertTrue($result['items'][3]['o']);
        self::assertSame(8, $result['items'][4]['l']);

        // Relu par l'éditeur sans rien perdre
        $exam = new Exam(new User());
        (new SubjectMapper())->replace($exam, $result['items']);
        self::assertCount(3, $exam->getQuestions());
        self::assertSame(4.0, $exam->getTotalPoints());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function mistakes(): iterable
    {
        $answers = static fn (bool ...$ok): array => array_map(static fn (bool $o, int $i): array => ['texte' => 'R'.$i, 'juste' => $o], $ok, array_keys($ok));
        yield 'énoncé vide' => [['enonce' => ' '], 'l\'énoncé est vide'];
        yield 'deux justes' => [['reponses' => $answers(true, true)], 'exactement 1 réponse juste (2 ici)'];
        yield 'aucune juste' => [['type' => 'plusieurs_reponses', 'reponses' => $answers(false, false)], 'aucune réponse n\'est juste'];
        yield 'une seule réponse' => [['reponses' => $answers(true)], 'au moins 2 réponses'];
        yield 'doublon' => [['reponses' => [['texte' => 'A', 'juste' => true], ['texte' => 'A', 'juste' => false]]], 'identiques'];
        yield 'trop de réponses' => [['reponses' => $answers(true, ...array_fill(0, 26, false))], 'au plus 26 réponses'];
        yield 'réponse sur deux lignes' => [['reponses' => [['texte' => "A\nB", 'juste' => true], ['texte' => 'C', 'juste' => false]]], 'une seule ligne'];
        yield 'rédigée avec réponses' => [['type' => 'redigee'], 'n\'a pas de réponses à cocher'];
        yield 'image' => [['enonce' => 'Voir ![carte](https://exemple.fr/carte.png)'], 'une image ne peut pas être proposée'];
        yield 'annexe inconnue' => [['enonce' => 'Voir [annexe:carte]'], 'l\'annexe « carte » n\'existe pas'];
        yield 'LaTeX inconnu' => [['enonce' => 'Soit $\commandeinconnue{x}$'], 'n\'est pas prise en charge'];
        yield 'points' => [['points' => 500], 'les points'];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('mistakes')]
    public function testMistakesAreExplainedWithTheQuestionNumber(array $change, string $expected): void
    {
        $errors = $this->read([['section' => 'Partie'] + self::GOOD, $change + self::GOOD])['errors'];

        self::assertNotSame([], $errors);
        self::assertStringStartsWith('Question 2 : ', $errors[0]);
        self::assertStringContainsString($expected, implode("\n", $errors));
    }

    public function testKeptQuestionsKeepTheirSectionAndSharedText(): void
    {
        $proposal = new QuestionProposal(new Exam(new User()), 'Claude', $this->read([
            ['section' => 'A', 'enonce' => 'q1'] + self::GOOD,
            ['section' => 'B', 'texte_commun' => 'T', 'enonce' => 'q2'] + self::GOOD,
            ['section' => 'B', 'texte_commun' => 'T', 'enonce' => 'q3'] + self::GOOD,
            ['section' => 'B', 'enonce' => 'q4'] + self::GOOD,
        ])['items']);
        // sec A, q1, sec B, grp T, q2, q3, q4
        $keep = static fn (int ...$kept): array => array_map(static fn (array $i): string => (string) ($i['e'] ?? $i['t'].($i['x'] ?? '')), $proposal->keep(array_values($kept)));

        self::assertSame(['A', 'q1'], $keep(1));
        self::assertSame(['B', 'T', 'q3'], $keep(5));
        self::assertSame(['B', 'T', 'q2', 'q3', 'q4'], $keep(4, 5, 6));
        self::assertSame(['B', 'q4'], $keep(6));
        self::assertSame([], $keep(0, 3, 99));
    }

    /**
     * @param list<array<string, mixed>> $questions
     *
     * @return array{items: list<array<string, mixed>>, errors: list<string>}
     */
    private function read(array $questions): array
    {
        return (new ProposedQuestions(new SubjectMapper()))->read(new Exam(new User()), $questions);
    }
}
