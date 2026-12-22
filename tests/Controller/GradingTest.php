<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\QuestionCounting;
use App\Grading\ExamGrades;
use App\Repository\ExamRepository;
use App\Repository\GradingVersionRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Ajuster le barème : essayer sans rien changer, enregistrer, revenir en arrière.
 */
final class GradingTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string URL = '/epreuves/derivation/notes/bareme';

    public function testATrialShowsTheNewGradesWithoutSavingThem(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $before = $this->grades($teacher);
        $client->request('GET', '/epreuves/derivation/notes');
        $client->clickLink('Ajuster le barème');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#changes-title');

        $client->submitForm('Essayer sur les copies', ['grading_form[multipleRule]' => 'all-or-nothing', 'grading_form[singleWrongPenalty]' => '0.5']);
        self::assertResponseRedirects(self::URL, 303);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('#grading-comparison .badge', 'Essai non enregistré');
        self::assertGreaterThan(0, $crawler->filter('.grading-changes tbody tr')->count());
        self::assertSame('all-or-nothing', $crawler->filter('#grading_form_multipleRule option[selected]')->attr('value'));

        self::assertSame($before, $this->grades($teacher), 'Un essai ne change aucune note.');
        self::assertSame(0, $this->versions($teacher));

        // Abandonner : le barème enregistré revient
        $client->submitForm('Abandonner l\'essai');
        $client->followRedirect();
        self::assertSelectorNotExists('#grading-comparison .badge');
        self::assertSelectorTextContains('#grading-comparison', 'sans rien enregistrer');
    }

    public function testSavingRecomputesTheGradesAndThePreviousScoringCanComeBack(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $before = $this->grades($teacher);
        $client->request('GET', self::URL);
        $client->submitForm('Enregistrer et recalculer les notes', ['grading_form[singleWrongPenalty]' => '0.5', 'grading_form[multipleRule]' => 'all-or-nothing']);
        self::assertResponseRedirects('/epreuves/derivation/notes', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'les notes sont recalculées');
        $adjusted = $this->grades($teacher);
        self::assertNotSame($before, $adjusted);
        self::assertSame(1, $this->versions($teacher));

        // Le barème remplacé se reprend à l'essai, puis s'enregistre
        $client->request('GET', self::URL);
        $client->submitForm('Essayer le barème remplacé');
        self::assertResponseRedirects(self::URL, 303);
        $client->followRedirect();
        self::assertSame($adjusted, $this->grades($teacher));
        $client->submitForm('Enregistrer et recalculer les notes');
        self::assertSame($before, $this->grades($teacher));
        self::assertSame(2, $this->versions($teacher));

        // Rien de nouveau : pas de version de plus
        $client->request('GET', self::URL);
        $client->submitForm('Enregistrer et recalculer les notes');
        self::assertSame(2, $this->versions($teacher));
    }

    public function testAQuestionCanBeExcludedOrGranted(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', self::URL);
        $client->submitForm('Enregistrer et recalculer les notes', [
            'grading_form[questions][0][counting]' => 'excluded',
            'grading_form[questions][1][counting]' => 'granted',
        ]);

        $exam = $this->exam($teacher);
        self::assertSame([0 => QuestionCounting::Excluded, 1 => QuestionCounting::Granted], $exam->getQuestionCountings());
        $sheet = static::getContainer()->get(ExamGrades::class)->of($exam);
        self::assertNotNull($sheet);
        self::assertSame(8.0, $sheet->maxPoints);
        self::assertNull($sheet->stats()['success'][0]);
        self::assertSame(100.0, $sheet->stats()['success'][1]);
        foreach ($sheet->present() as $row) {
            self::assertSame(0.0, $row->scores[0]->points);
            self::assertSame($sheet->maxByQuestion[1], $row->scores[1]->points);
        }

        $client->request('GET', '/epreuves/derivation/notes');
        self::assertSelectorTextContains('main', 'question 1 (non comptée), question 2 (tous les points à tous)');
        $client->request('GET', '/epreuves/derivation/notes.csv');
        self::assertStringContainsString('"Q1 (non comptée)"', (string) $client->getResponse()->getContent());
    }

    public function testInvalidSettingsAreRefusedNextToTheirField(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $before = $this->grades($teacher);
        $client->request('GET', self::URL);
        $client->submitForm('Essayer sur les copies', ['grading_form[questions][0][points]' => 'beaucoup', 'grading_form[questions][1][scoring]' => 'nimportequoi=3']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.form-summary a[href="#grading_form_questions_0_points"]');
        self::assertSelectorExists('.form-summary a[href="#grading_form_questions_1_scoring"]');
        self::assertSelectorTextContains('#grading-comparison', 'Essai refusé');
        self::assertSame($before, $this->grades($teacher));
    }

    public function testAChangeMadeElsewhereIsNotOverwritten(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', self::URL);
        $this->exam($teacher)->getScoring()->singleWrongPenalty = 0.25;
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->submitForm('Enregistrer et recalculer les notes', ['grading_form[multipleRule]' => 'all-or-nothing']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'a changé depuis l\'ouverture');
        self::assertSame(0.25, $this->exam($teacher)->getScoring()->singleWrongPenalty);
    }

    public function testWithoutGradesThereIsNothingToAdjust(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/thermo/notes/bareme');
        self::assertResponseRedirects('/epreuves/thermo/notes', 303);
    }

    public function testAnotherTeacherCannotSeeIt(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->loginUser(self::createTeacher());
        $client->request('GET', self::URL);
        self::assertResponseStatusCodeSame(404);
    }

    private function exam(User $teacher): Exam
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'derivation') ?? throw new \LogicException('Épreuve introuvable.');
        $entityManager->refresh($exam);

        return $exam;
    }

    /** @return list<float|null> */
    private function grades(User $teacher): array
    {
        return array_map(static fn ($row): ?float => $row->grade, static::getContainer()->get(ExamGrades::class)->of($this->exam($teacher))->rows ?? []);
    }

    private function versions(User $teacher): int
    {
        return static::getContainer()->get(GradingVersionRepository::class)->count(['exam' => $this->exam($teacher)]);
    }
}
