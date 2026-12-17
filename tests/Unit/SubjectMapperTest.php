<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Demo\DemoData;
use App\Entity\Answer;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\User;
use App\Exam\InvalidSubjectException;
use App\Exam\SubjectMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SubjectMapperTest extends TestCase
{
    public function testDemoSubjectRoundTrips(): void
    {
        $subject = (new DemoData())->subject();
        $exam = new Exam(new User(), 'Dérivation');
        $mapper = new SubjectMapper();

        $mapper->replace($exam, $subject);
        $back = $mapper->toArray($exam);

        self::assertCount(\count($subject), $back);
        foreach ($subject as $i => $item) {
            foreach ($item as $key => $value) {
                self::assertEquals($value, $back[$i][$key], \sprintf('Élément %d, clé %s', $i, $key));
            }
        }
        self::assertSame(9.0, $exam->getTotalPoints());
    }

    public function testReplacingKeepsOrderAndPositions(): void
    {
        $exam = new Exam(new User(), 'X');
        $mapper = new SubjectMapper();
        $mapper->replace($exam, [['k' => 'sec', 't' => 'A'], ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Q1', 'a' => [['t' => 'Oui', 'ok' => true]]]]);
        $mapper->replace($exam, [['k' => 'q', 'ty' => 'm', 'p' => '1,5', 'e' => 'Q2', 'a' => []]]);

        self::assertCount(1, $exam->getItems());
        $question = $exam->getItems()->first();
        self::assertInstanceOf(Question::class, $question);
        self::assertSame(0, $question->getPosition());
        self::assertSame(1.5, $question->getPoints());
    }

    public function testGroupedQuestionWithoutSharedTextIsUngrouped(): void
    {
        $exam = new Exam(new User(), 'X');
        (new SubjectMapper())->replace($exam, [
            ['k' => 'sec', 't' => 'A'],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Orpheline', 'g' => true, 'a' => []],
            ['k' => 'grp', 't' => 'Doc', 'x' => 'Texte'],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Rattachée', 'g' => true, 'a' => []],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Rattachée aussi', 'g' => true, 'a' => []],
        ]);

        self::assertSame([false, true, true], array_map(static fn (Question $q): bool => $q->isGrouped(), $exam->getQuestions()));
    }

    public function testSingleChoiceKeepsOnlyTheFirstCorrectAnswer(): void
    {
        $exam = new Exam(new User(), 'X');
        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Q', 'a' => [['t' => 'A', 'ok' => false], ['t' => 'B', 'ok' => true], ['t' => 'C', 'ok' => true]]],
        ]);

        self::assertSame([false, true, false], $exam->getQuestions()[0]->getAnswers()->map(static fn (Answer $a): bool => $a->isCorrect())->getValues());
    }

    public function testAnswerLinesOfAnOpenQuestionRoundTrip(): void
    {
        $exam = new Exam(new User(), 'X');
        $mapper = new SubjectMapper();
        $mapper->replace($exam, [
            ['k' => 'q', 'ty' => 'o', 'p' => 2, 'e' => 'Réglée', 'l' => 4, 'lh' => 7.5, 'd' => false],
            ['k' => 'q', 'ty' => 'o', 'p' => 2, 'e' => 'Par défaut', 'l' => 3, 'lh' => ''],
        ]);

        [$set, $default] = $mapper->toArray($exam);
        self::assertSame([4, 7.5, false], [$set['l'], $set['lh'], $set['d']]);
        self::assertSame(3, $default['l']);
        self::assertArrayNotHasKey('lh', $default, 'Hauteur non choisie : valeur par défaut de la copie');
        self::assertArrayNotHasKey('d', $default);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidSubjects(): iterable
    {
        yield 'pas une liste' => [['k' => 'sec'], 'illisible'];
        yield 'élément inconnu' => [[['k' => 'img']], 'type inconnu'];
        yield 'type de question' => [[['k' => 'q', 'ty' => 'x']], 'type de question inconnu'];
        yield 'points négatifs' => [[['k' => 'q', 'ty' => 'u', 'p' => -1]], 'points'];
        yield 'ligne trop basse' => [[['k' => 'q', 'ty' => 'o', 'p' => 1, 'l' => 3, 'lh' => 2]], 'hauteur d\'une ligne'];
        yield 'pointillés illisibles' => [[['k' => 'q', 'ty' => 'o', 'p' => 1, 'l' => 3, 'd' => 'oui']], 'pointillés'];
        yield 'trop de réponses' => [[['k' => 'q', 'ty' => 'm', 'p' => 1, 'a' => array_fill(0, 27, ['t' => 'x', 'ok' => false])]], 'au plus 26 réponses'];
        yield 'lignes' => [[['k' => 'q', 'ty' => 'o', 'p' => 1, 'l' => 0]], 'lignes'];
        yield 'texte non chaîne' => [[['k' => 'sec', 't' => ['x']]], 'texte illisible'];
    }

    public function testProblemsListsEveryRefusedElement(): void
    {
        $tooMany = ['k' => 'q', 'ty' => 'm', 'p' => 1, 'e' => 'Q', 'a' => array_fill(0, 27, ['t' => 'x', 'ok' => false])];
        $problems = (new SubjectMapper())->problems([['k' => 'sec', 't' => 'Partie'], $tooMany, ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Ok', 'a' => []], $tooMany]);

        self::assertSame([2, 4], array_keys($problems));
        self::assertSame('une question compte au plus 26 réponses, de A à Z (27 ici). Retirez des réponses ou partagez la question en deux.', $problems[2]);
    }

    #[DataProvider('invalidSubjects')]
    public function testInvalidSubjectsAreRefusedWithAReadableMessage(mixed $items, string $message): void
    {
        $exam = new Exam(new User(), 'X');
        (new SubjectMapper())->replace($exam, [['k' => 'sec', 't' => 'Existant']]);

        try {
            (new SubjectMapper())->replace($exam, $items);
            self::fail('Sujet invalide accepté.');
        } catch (InvalidSubjectException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertCount(1, $exam->getItems(), 'Le sujet en base reste intact.');
    }
}
