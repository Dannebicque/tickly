<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\StudentList;
use App\Entity\User;
use App\Repository\StudentListRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Modifier une liste d'élèves après l'import : corriger, retirer, ajouter.
 */
final class StudentListEditTest extends WebTestCase
{
    use LoggedInClientTrait;

    private function createList(User $teacher): StudentList
    {
        $list = new StudentList($teacher, 'Terminale 2');
        $list->addStudent('Martin', 'Rose', '22134087');
        $list->addStudent('Petit', 'Noah', '22134088');
        $list->addStudent('Roux', 'Léa', null);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($list);
        $entityManager->flush();

        return $list;
    }

    public function testEditRemoveAndAdd(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $id = $this->createList($teacher)->getId();

        $client->request('GET', '/eleves/'.$id);
        $client->clickLink('Modifier la liste');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('label.sr-only:contains("Numéro de Martin Rose")');

        // Lignes triées par nom : Martin, Petit, Roux
        $client->submitForm('Enregistrer la liste', [
            'student_list_edit_form[name]' => 'Terminale 2, groupe B',
            'student_list_edit_form[students][0][firstName]' => 'Rosalie',
            'student_list_edit_form[students][1][remove]' => true,
            'student_list_edit_form[students][2][number]' => '22134099',
            'student_list_edit_form[newStudents][0][lastName]' => 'Durand',
            'student_list_edit_form[newStudents][0][firstName]' => 'Inès',
            'student_list_edit_form[newStudents][0][number]' => '22134100',
        ]);
        self::assertResponseRedirects('/eleves/'.$id, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '1 élève ajouté, 1 élève retiré');
        self::assertSelectorTextContains('h1', 'Terminale 2, groupe B');

        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $list = static::getContainer()->get(StudentListRepository::class)->find($id);
        self::assertInstanceOf(StudentList::class, $list);
        $students = array_map(static fn ($s): string => $s->getFullName().' '.$s->getNumber(), $list->getStudents()->toArray());
        sort($students);
        self::assertSame(['Inès Durand 22134100', 'Léa Roux 22134099', 'Rosalie Martin 22134087'], $students);
    }

    public function testErrorsAreListedAndLinked(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $id = $this->createList($teacher)->getId();

        $client->request('GET', '/eleves/'.$id.'/modifier');
        $client->submitForm('Enregistrer la liste', [
            'student_list_edit_form[students][0][lastName]' => '',
            'student_list_edit_form[students][2][number]' => '22134088',
            'student_list_edit_form[newStudents][0][firstName]' => 'Sans nom',
            'student_list_edit_form[newStudents][1][lastName]' => 'Court',
            'student_list_edit_form[newStudents][1][number]' => '12',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorTextContains('[role="alert"]', 'Le formulaire contient 4 erreurs.');
        self::assertSelectorExists('[role="alert"] a[href="#student_list_edit_form_students_0_lastName"]');
        self::assertSelectorTextContains('#student_list_edit_form_students_2_number_error1', 'Le numéro 22134088 est déjà celui de Noah Petit');
        self::assertSelectorTextContains('#student_list_edit_form_newStudents_0_lastName_error1', 'Indiquez le nom');
        self::assertSelectorTextContains('#student_list_edit_form_newStudents_1_number_error1', 'de 4 à 12 chiffres');
    }

    public function testAnotherTeachersListIsNotFound(): void
    {
        $client = self::createLoggedInClient();
        $list = $this->createList(self::createTeacher());

        $client->request('GET', '/eleves/'.$list->getId().'/modifier');
        self::assertResponseStatusCodeSame(404);
    }
}
