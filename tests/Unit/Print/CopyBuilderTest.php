<?php

declare(strict_types=1);

namespace App\Tests\Unit\Print;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\AnswerSheet;
use App\Exam\SubjectMapper;
use App\Print\CopyBuilder;
use App\Twig\FormatExtension;
use PHPUnit\Framework\TestCase;

final class CopyBuilderTest extends TestCase
{
    /** Deux parties : 4 questions libres, puis un texte commun et ses 2 questions, et une question rédigée. */
    private function exam(): Exam
    {
        $choices = [['t' => 'Oui', 'ok' => true], ['t' => 'Non', 'ok' => false], ['t' => 'Peut-être', 'ok' => false], ['t' => '$\frac{1}{2}$', 'ok' => false]];
        $q = static fn (string $e, bool $g = false): array => ['k' => 'q', 'e' => $e, 'ty' => 'u', 'p' => 1, 'g' => $g, 'a' => $choices];
        $exam = (new Exam(new User(), 'Contrôle'))->setShuffleSeed(1234);
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'Partie A'],
            $q('Q1'), $q('Q2'), $q('Q3'), $q('Q4'),
            ['k' => 'sec', 't' => 'Partie B'],
            ['k' => 'grp', 't' => 'Texte', 'x' => 'Lisez.'],
            $q('Q5', true), $q('Q6', true),
            ['k' => 'q', 'e' => 'Q7', 'ty' => 'o', 'p' => 2, 'g' => false, 'l' => 4, 'a' => []],
        ]);

        return $exam;
    }

    private function builder(): CopyBuilder
    {
        return new CopyBuilder(new FormatExtension());
    }

    /**
     * @param array<string, mixed> $copy
     *
     * @return list<string> ordre des éléments, par leur texte
     */
    private function order(array $copy): array
    {
        return array_map(static fn (array $item): string => match ($item['k']) {
            'sec' => $item['t'][0]['t'],
            'grp' => 'grp',
            default => $item['e'][0]['t'],
        }, $copy['items']);
    }

    public function testSameSeedGivesSameCopies(): void
    {
        $exam = $this->exam();

        self::assertSame($this->builder()->build($exam, [1, 2, 3]), $this->builder()->build($exam, [1, 2, 3]));
        self::assertSame($this->builder()->build($exam, [1, 2, 3])['copies'][2], $this->builder()->build($exam, [3])['copies'][0]);
    }

    public function testShuffleKeepsPartsAndSharedTextsTogether(): void
    {
        $orders = [];
        foreach ($this->builder()->build($this->exam(), range(1, 20))['copies'] as $copy) {
            $order = $this->order($copy);
            self::assertSame('Partie A', $order[0]);
            self::assertSame('Partie B', $order[5]);
            self::assertEqualsCanonicalizing(['Q1', 'Q2', 'Q3', 'Q4'], \array_slice($order, 1, 4));
            $grp = array_search('grp', $order, true);
            self::assertSame(['grp', 'Q5', 'Q6'], \array_slice($order, (int) $grp, 3));
            $orders[] = implode(',', $order);

            // Questions numérotées dans l'ordre de la copie
            $numbers = array_column(array_filter($copy['items'], static fn (array $i): bool => 'q' === $i['k']), 'n');
            self::assertSame(range(1, 7), $numbers);
        }
        self::assertGreaterThan(1, \count(array_unique($orders)), 'Les copies ne sont pas toutes dans le même ordre.');
    }

    public function testAnswerKeyMatchesDisplayedAnswers(): void
    {
        $copy = $this->builder()->build($this->exam(), [5])['copies'][0];
        $questions = array_values(array_filter($copy['items'], static fn (array $i): bool => 'q' === $i['k']));
        $original = ['Oui', 'Non', 'Peut-être', '$\frac{1}{2}$'];

        foreach ($copy['key'] as $n => $entry) {
            if ([] === $entry['a']) {
                continue; // question rédigée
            }
            self::assertEqualsCanonicalizing([0, 1, 2, 3], $entry['a']);
            $shown = $questions[$n]['a'];
            foreach ($entry['a'] as $position => $source) {
                $expected = $original[$source];
                $text = $shown[$position][0]['t'] ?? '$'.$shown[$position][0]['m'].'$';
                self::assertSame(str_starts_with($expected, '$') ? '$frac(1, 2)$' : $expected, $text);
            }
        }
    }

    /** AMC : groupe [shuffle=false] et question [ordered], dans une épreuve qui mélange le reste. */
    public function testSectionsAndAnswersCanKeepTheirOrder(): void
    {
        $choices = [['t' => '0', 'ok' => false], ['t' => '1', 'ok' => false], ['t' => '2', 'ok' => true]];
        $q = static fn (string $e, bool $inOrder = false): array => ['k' => 'q', 'e' => $e, 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => $choices] + ($inOrder ? ['o' => true] : []);
        $exam = (new Exam(new User(), 'Partiel'))->setShuffleSeed(99);
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'Définitions', 'x' => 'Rédigez.', 'o' => true],
            $q('D1'), $q('D2'), $q('D3'),
            ['k' => 'sec', 't' => 'QCM'],
            $q('Q1'), $q('Q2'), $q('Q3'), $q('Q4'),
            ['k' => 'sec', 't' => 'Auto-évaluation', 'o' => true],
            $q('Échelle', true),
        ]);

        $shuffled = [];
        foreach ($this->builder()->build($exam, range(1, 12))['copies'] as $copy) {
            $order = $this->order($copy);
            self::assertSame(['Définitions', 'D1', 'D2', 'D3', 'QCM'], \array_slice($order, 0, 5), 'Section dans l\'ordre');
            self::assertSame(['Auto-évaluation', 'Échelle'], \array_slice($order, 9));
            self::assertSame([0, 1, 2], end($copy['key'])['a'], 'Réponses de l\'échelle dans l\'ordre');
            self::assertSame([['t' => 'Rédigez.']], $copy['items'][0]['x'], 'Consigne de la section');
            $shuffled[] = implode(',', \array_slice($order, 5, 4));
        }
        self::assertGreaterThan(1, \count(array_unique($shuffled)), 'Les questions du QCM restent mélangées.');
    }

    public function testNoShuffleKeepsTheSubjectOrder(): void
    {
        $exam = $this->exam();
        $exam->getSettings()->shuffleQuestions = false;
        $exam->getSettings()->shuffleAnswers = false;
        $copy = $this->builder()->build($exam, [7])['copies'][0];

        self::assertSame(['Partie A', 'Q1', 'Q2', 'Q3', 'Q4', 'Partie B', 'grp', 'Q5', 'Q6', 'Q7'], $this->order($copy));
        self::assertSame([0, 1, 2, 3], $copy['key'][0]['a']);
        self::assertSame(1, $copy['key'][0]['q']);
    }

    public function testHeaderAndOpenQuestion(): void
    {
        $exam = $this->exam();
        $exam->getSettings()->answerSheet = AnswerSheet::Inline;
        $data = $this->builder()->build($exam, [12]);

        self::assertSame('0012', $data['copies'][0]['no']);
        self::assertFalse($data['exam']['separate']);
        self::assertSame('8', $data['exam']['totalPoints']);
        self::assertSame(7, $data['exam']['questionCount']);
        self::assertFalse($data['exam']['hasMultiple']);
        $open = array_values(array_filter($data['copies'][0]['items'], static fn (array $i): bool => 'o' === ($i['ty'] ?? null)))[0];
        self::assertSame(4, $open['l']);
        self::assertSame(['0', '0,5', '1', '1,5', '2'], $open['steps']);
    }

    public function testOpenQuestionLinesPointsAndSharedTextRange(): void
    {
        $exam = $this->exam();
        $exam->getSettings()->shuffleQuestions = false;
        $open = $exam->getQuestions()[6];
        $open->setLineHeight(6.5)->setDottedLines(false);
        $items = $this->builder()->build($exam, [1])['copies'][0]['items'];

        $question = array_values(array_filter($items, static fn (array $i): bool => 'o' === ($i['ty'] ?? null)))[0];
        self::assertSame([4, 6.5, false, '2 pts'], [$question['l'], $question['lh'], $question['d'], $question['pl']]);
        $shared = array_values(array_filter($items, static fn (array $i): bool => 'grp' === $i['k']))[0];
        self::assertSame('Questions 5 à 6', $shared['r'], 'Comme l\'aperçu : questions concernées en tête du texte commun');
        self::assertSame('1 pt', $items[1]['pl']);
        self::assertSame('Question 4', CopyBuilder::questionRange([4]));
    }

    public function testPreviewSettingsFollowTheCopy(): void
    {
        $exam = $this->exam();
        $preview = $this->builder()->previewSettings($exam);
        $header = $this->builder()->build($exam, [1])['exam'];

        self::assertSame([$header['code'], $header['digits'], $header['separate'], $header['showPoints']], [$preview['examCode'], $preview['digits'], $preview['separate'], $preview['showPoints']]);
        self::assertSame($header['rules'], [$preview['rules']['u']], 'Mêmes consignes de barème que la copie');
    }

    public function testCopyCountDefaultsWhenNotSet(): void
    {
        $exam = $this->exam();
        self::assertSame(CopyBuilder::DEFAULT_COPIES, CopyBuilder::copyCount($exam));
        $exam->getSettings()->copies = 3;
        self::assertCount(3, $this->builder()->build($exam)['copies']);
    }

    public function testGradingSteps(): void
    {
        self::assertSame([0.0, 0.5, 1.0], CopyBuilder::gradingSteps(1));
        self::assertSame([0.0, 1.0, 2.0, 3.0, 4.0, 5.0], CopyBuilder::gradingSteps(5));
    }
}
