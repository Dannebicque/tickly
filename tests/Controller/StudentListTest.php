<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\StudentList;
use App\Entity\User;
use App\Repository\ExamRepository;
use App\Repository\StudentListRepository;
use App\Tests\Support\LoggedInClientTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class StudentListTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testDemoListIsListedWithItsExam(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/eleves');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody tr', '1re spé maths, groupes A et B');
        self::assertSelectorTextContains('tbody tr', '52');
        self::assertSelectorTextContains('tbody tr', 'Dérivation, contrôle 2');

        $client->clickLink('1re spé maths, groupes A et B');
        self::assertSelectorTextContains('h1', '1re spé maths, groupes A et B');
        self::assertSelectorTextContains('main', '22134087');
    }

    public function testEmptyStateInvitesToImport(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/eleves');

        self::assertSelectorTextContains('.empty h2', 'Aucune liste pour l\'instant');
    }

    public function testUploadedCsvIsPreviewedThenCreated(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, mb_convert_encoding("Numéro;Nom;Prénom\n22134087;Petit;Noah\n;Lefèvre;Zoé\n", 'Windows-1252', 'UTF-8'));

        $client->request('GET', '/eleves/nouvelle');
        $client->submitForm('Voir l\'aperçu', [
            'student_list_import_form[name]' => 'Terminale, groupe 2',
            'student_list_import_form[file]' => new UploadedFile($path, 'eleves.csv', 'text/csv', test: true),
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#preview-title', 'Aperçu : 2 élèves');
        self::assertSelectorTextContains('main', 'Lefèvre');
        self::assertSelectorTextContains('main', 'Un élève n\'a pas de numéro');
        self::assertCount(0, $this->lists($teacher), 'L\'aperçu n\'enregistre rien.');

        // Le texte du fichier est repris dans le champ : la création n'a pas besoin du fichier
        $client->submitForm('Créer la liste de 2 élèves');
        $lists = $this->lists($teacher);
        self::assertCount(1, $lists);
        self::assertResponseRedirects('/eleves/'.$lists[0]->getId(), 303);
        self::assertSame('Terminale, groupe 2', $lists[0]->getName());
        self::assertSame(['Lefèvre', 'Petit'], $lists[0]->getStudents()->map(static fn ($s) => $s->getLastName())->getValues());
        self::assertNull($lists[0]->getStudents()->first()->getNumber());

        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Liste « Terminale, groupe 2 » créée : 2 élèves.');
    }

    public function testErrorsAreShownAndNothingIsCreated(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $client->request('GET', '/eleves/nouvelle');
        $client->submitForm('Voir l\'aperçu', [
            'student_list_import_form[name]' => 'TD 3',
            'student_list_import_form[source]' => "Numéro\tNom\tPrénom\n123\tPetit\tNoah\n",
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('title', 'Erreur');
        self::assertSelectorTextContains('[role=alert]', 'Ligne 2 : le numéro « 123 » de Noah Petit doit compter de 4 à 12 chiffres');
        self::assertSelectorNotExists('#preview-title');
        self::assertSame([], $this->lists($teacher));
    }

    public function testEmptyFormIsRefusedAccessibly(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/eleves/nouvelle');
        $client->submitForm('Voir l\'aperçu');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'Le formulaire contient 2 erreurs.');
        self::assertSelectorTextContains('.form-summary', 'Choisissez un fichier ou collez la liste des élèves.');
    }

    public function testListIsAttachedToAnExamThenDeleted(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $list = $this->lists($teacher)[0];

        $client->request('GET', '/epreuves/thermo/modifier');
        $client->submitForm('Enregistrer', ['exam_form[studentList]' => (string) $list->getId()]);
        self::assertSame($list->getId(), $this->exam($teacher, 'thermo')->getStudentList()?->getId());

        $client->request('GET', '/eleves/'.$list->getId().'/supprimer');
        self::assertSelectorTextContains('main', 'n\'auront plus de liste d\'élèves');
        $client->submitForm('Supprimer définitivement');

        self::assertResponseRedirects('/eleves', 303);
        self::assertSame([], $this->lists($teacher));
        self::assertNull($this->exam($teacher, 'thermo')->getStudentList());
    }

    public function testOtherTeachersListIsHidden(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $list = $this->lists($teacher)[0];

        $client->loginUser(self::createTeacher());
        $client->request('GET', '/eleves/'.$list->getId());
        self::assertResponseStatusCodeSame(404);

        // Ni proposée dans le formulaire d'une épreuve
        $client->request('GET', '/epreuves/nouvelle');
        self::assertSelectorNotExists('select[name="exam_form[studentList]"]');
        self::assertSelectorTextContains('main', 'Vous n\'avez pas encore de liste.');
    }

    /**
     * @return list<StudentList>
     *
     * @phpstan-impure
     */
    private function lists(User $teacher): array
    {
        $repository = static::getContainer()->get(StudentListRepository::class);
        static::getContainer()->get('doctrine')->getManager()->clear();

        return $repository->findBy(['owner' => $teacher->getId()]);
    }

    private function exam(User $teacher, string $slug): \App\Entity\Exam
    {
        static::getContainer()->get('doctrine')->getManager()->clear();

        return static::getContainer()->get(ExamRepository::class)->findOneBy(['owner' => $teacher->getId(), 'slug' => $slug])
            ?? self::fail('Épreuve introuvable.');
    }
}
