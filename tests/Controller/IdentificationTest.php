<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\Student;
use App\Entity\User;
use App\Exam\ExamStep;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class IdentificationTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testDemoCopiesAreMatchedAndProblemsShown(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $crawler = $client->request('GET', '/epreuves/derivation/identification');

        self::assertResponseIsSuccessful();
        self::assertSame(['51', '48', '0', '3', '3'], $crawler->filter('.kpi b')->each(static fn ($b): string => $b->text()));
        self::assertSelectorTextContains('.metro', '3');
        self::assertCount(51, $crawler->filter('.id-table tbody tr'));

        $crawler = $client->request('GET', '/epreuves/derivation/identification?filtre=a-regler');
        self::assertSame(['12', '31', '44'], $crawler->filter('.id-table tbody tr td:first-child')->each(static fn ($td): string => $td->text()));
        self::assertSelectorTextContains('.id-table', 'Numéro de Gabriel Durand');
        self::assertSelectorTextContains('.id-table', 'Numéro illisible');

        $crawler = $client->request('GET', '/epreuves/derivation/identification?filtre=sans-copie');
        self::assertCount(3, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody', 'Roux Rose');
    }

    public function testTeacherSettlesEachCopyThenValidates(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);

        // Rose Roux est proposée en premier pour la copie 44 (un chiffre d'écart)
        $crawler = $client->request('GET', '/epreuves/derivation/identification/copies/44');
        self::assertSelectorTextContains('h1', 'Copie 44');
        self::assertSame('Roux Rose (22134229)', $crawler->filter('#copy-student option[selected]')->text());
        $client->submitForm('Enregistrer');
        self::assertResponseRedirects('/epreuves/derivation/identification', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'La copie 44 est associée à Rose Roux.');

        // Copie 31 : numéro incomplet, Noah Petit choisi dans la liste
        $client->request('GET', '/epreuves/derivation/identification/copies/31');
        $client->submitForm('Enregistrer', ['student' => (string) $this->student($teacher, '22134087')->getId()]);

        $crawler = $client->followRedirect();
        self::assertSame(['51', '49', '2', '0', '1'], $crawler->filter('.kpi b')->each(static fn ($b): string => $b->text()));

        $client->submitForm('Valider l\'identification et voir les notes');
        self::assertResponseRedirects('/epreuves/derivation/notes', 303);
        self::assertTrue($this->exam($teacher, 'derivation')->isDone(ExamStep::Identification));
    }

    public function testCopyCanBeIgnoredThenGivenBackToTheNumberRead(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/identification/copies/12');
        $client->submitForm('Enregistrer', ['student' => 'ignore']);
        self::assertSame([12 => null], $this->exam($teacher, 'derivation')->getCopyAssignments());

        $client->request('GET', '/epreuves/derivation/identification/copies/12');
        self::assertSelectorTextContains('.lead', 'Copie écartée.');
        $client->submitForm('Enregistrer', ['student' => 'auto']);
        self::assertSame([], $this->exam($teacher, 'derivation')->getCopyAssignments());
    }

    public function testValidationIsRefusedWhileCopiesRemain(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/identification');
        self::assertSelectorNotExists('form[action$="/identification/valider"]');
        self::assertSelectorTextContains('main', 'Réglez d\'abord les 3 copies signalées');

        // Même jeton que les autres formulaires de l'étape
        $crawler = $client->request('GET', '/epreuves/derivation/identification?filtre=sans-copie');
        $client->request('POST', '/epreuves/derivation/identification/valider', ['_token' => $this->token($crawler)]);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Il reste 3 copies à identifier.');
        self::assertFalse($this->exam($teacher, 'derivation')->isDone(ExamStep::Identification));
    }

    public function testAbsenceReasonsAreSaved(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $rose = $this->student($teacher, '22134229');
        $client->request('GET', '/epreuves/derivation/identification?filtre=sans-copie');
        $client->submitForm('Enregistrer les motifs', ['absences['.$rose->getId().']' => 'excused']);

        self::assertResponseRedirects('/epreuves/derivation/identification?filtre=sans-copie', 303);
        self::assertSame('excused', $this->exam($teacher, 'derivation')->getAbsences()[$rose->getId()]);
    }

    public function testListIsChosenFromTheStep(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/thermo/identification');
        self::assertSelectorTextContains('#list-title', 'Choisissez la liste d\'élèves');

        $client->submitForm('Utiliser cette liste');
        self::assertResponseRedirects('/epreuves/thermo/identification', 303);
        self::assertSame('1re spé maths, groupes A et B', $this->exam($teacher, 'thermo')->getStudentList()?->getName());
    }

    public function testChangingTheListForgetsManualChoices(): void
    {
        $exam = new Exam(new User());
        $exam->assignCopy(3, 7);
        $exam->setStudentList(new \App\Entity\StudentList(new User(), 'Autre'));

        self::assertSame([], $exam->getCopyAssignments());
    }

    public function testOtherTeachersCopyIsHidden(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->loginUser(self::createTeacher());
        $client->request('GET', '/epreuves/derivation/identification/copies/12');

        self::assertResponseStatusCodeSame(404);
    }

    private function token(\Symfony\Component\DomCrawler\Crawler $crawler): string
    {
        return (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
    }

    private function student(User $teacher, string $number): Student
    {
        $list = $this->exam($teacher, 'derivation')->getStudentList();
        foreach ($list?->getStudents() ?? [] as $student) {
            if ($student->getNumber() === $number) {
                return $student;
            }
        }

        self::fail('Élève introuvable.');
    }

    private function exam(User $teacher, string $slug): Exam
    {
        static::getContainer()->get('doctrine')->getManager()->clear();

        return static::getContainer()->get(ExamRepository::class)->findOneBy(['owner' => $teacher->getId(), 'slug' => $slug])
            ?? self::fail('Épreuve introuvable.');
    }
}
