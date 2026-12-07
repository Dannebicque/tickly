<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Student;
use App\Entity\StudentList;
use App\Entity\User;
use App\Form\StudentListEditFormType;
use App\Form\StudentListImportFormType;
use App\Repository\ExamRepository;
use App\Repository\StudentListRepository;
use App\Roster\Roster;
use App\Roster\RosterParser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/eleves')]
final class StudentListController extends AbstractController
{
    public function __construct(
        private readonly StudentListRepository $lists,
        private readonly ExamRepository $exams,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'app_student_list_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('student_list/index.html.twig', [
            'lists' => $this->lists->summaries($user),
            'usedBy' => $this->examsByList($user),
        ]);
    }

    #[Route('/nouvelle', name: 'app_student_list_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user, RosterParser $parser): Response
    {
        $form = $this->createForm(StudentListImportFormType::class);
        $form->handleRequest($request);
        $roster = null;

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, file: ?UploadedFile, source: string} $data */
            $data = $form->getData();
            $text = null !== $data['file'] ? (string) file_get_contents($data['file']->getPathname()) : $data['source'];
            $roster = $parser->parse($text);

            $create = $form->get('create');
            if ($create instanceof ClickableInterface && $create->isClicked() && $roster->isValid()) {
                $list = $this->createList($user, $data['name'], $roster);

                return $this->redirectToRoute('app_student_list_show', ['id' => $list->getId()], Response::HTTP_SEE_OTHER);
            }

            // Aperçu : le texte lu (même venu d'un fichier) reste dans le champ, pour le corriger sur place
            $form = $this->createForm(StudentListImportFormType::class, ['name' => $data['name'], 'source' => RosterParser::utf8($text)]);
        }

        $failed = $form->isSubmitted() || (null !== $roster && !$roster->isValid());

        return $this->render('student_list/new.html.twig', [
            'form' => $form,
            'roster' => $roster,
        ], new Response(status: $failed ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}', name: 'app_student_list_show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $list = $this->find($user, $id);

        return $this->render('student_list/show.html.twig', [
            'list' => $list,
            'exams' => $this->exams->findBy(['owner' => $user, 'studentList' => $list], ['title' => 'ASC']),
        ]);
    }

    #[Route('/{id<\d+>}/modifier', name: 'app_student_list_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user, int $id): Response
    {
        $list = $this->find($user, $id);
        $students = array_values($list->getStudents()->toArray());
        $form = $this->createForm(StudentListEditFormType::class, [
            'name' => $list->getName(),
            'students' => array_map(static fn (Student $s): array => ['lastName' => $s->getLastName(), 'firstName' => $s->getFirstName(), 'number' => $s->getNumber() ?? '', 'remove' => false], $students),
            'newStudents' => array_fill(0, StudentListEditFormType::NEW_ROWS, ['lastName' => '', 'firstName' => '', 'number' => '']),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, students: array<int, array{lastName: string, firstName: string, number: string, remove: bool}>, newStudents: list<array{lastName: string, firstName: string, number: string}>} $data */
            $data = $form->getData();
            $list->setName($data['name']);
            $removed = 0;
            foreach ($students as $i => $student) {
                $row = $data['students'][$i] ?? null;
                if (null === $row) {
                    continue;
                }
                if ($row['remove']) {
                    $list->removeStudent($student);
                    ++$removed;
                    continue;
                }
                $student->update(trim($row['lastName']), trim($row['firstName']), trim($row['number']));
            }
            $added = 0;
            foreach ($data['newStudents'] as $row) {
                if ('' !== trim($row['lastName'])) {
                    $list->addStudent(trim($row['lastName']), trim($row['firstName']), trim($row['number']));
                    ++$added;
                }
            }
            $this->entityManager->flush();

            $changes = array_filter([
                $added > 0 ? \sprintf('%d élève%s ajouté%2$s', $added, $added > 1 ? 's' : '') : null,
                $removed > 0 ? \sprintf('%d élève%s retiré%2$s', $removed, $removed > 1 ? 's' : '') : null,
            ]);
            $this->addFlash('ok', \sprintf('Liste « %s » enregistrée%s.', $list->getName(), [] === $changes ? '' : ' : '.implode(', ', $changes)));

            return $this->redirectToRoute('app_student_list_show', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('student_list/edit.html.twig', [
            'list' => $list,
            'form' => $form,
            'exams' => $this->exams->findBy(['owner' => $user, 'studentList' => $list], ['title' => 'ASC']),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/supprimer', name: 'app_student_list_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, #[CurrentUser] User $user, int $id): Response
    {
        $list = $this->find($user, $id);
        if (!$request->isMethod('POST')) {
            return $this->render('student_list/delete.html.twig', [
                'list' => $list,
                'exams' => $this->exams->findBy(['owner' => $user, 'studentList' => $list], ['title' => 'ASC']),
            ]);
        }
        if (!$this->isCsrfTokenValid('delete-student-list-'.$id, $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Confirmez à nouveau la suppression.');

            return $this->redirectToRoute('app_student_list_delete', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $this->entityManager->remove($list);
        $this->entityManager->flush();
        $this->addFlash('ok', \sprintf('Liste « %s » supprimée.', $list->getName()));

        return $this->redirectToRoute('app_student_list_index', status: Response::HTTP_SEE_OTHER);
    }

    private function createList(User $user, string $name, Roster $roster): StudentList
    {
        $list = new StudentList($user, $name);
        foreach ($roster->students as $student) {
            $list->addStudent($student['lastName'], $student['firstName'], $student['number']);
        }
        $this->entityManager->persist($list);
        $this->entityManager->flush();

        $count = \count($roster->students);
        $this->addFlash('ok', \sprintf('Liste « %s » créée : %d élève%s.', $list->getName(), $count, $count > 1 ? 's' : ''));
        foreach ($roster->warnings as $warning) {
            $this->addFlash('warn', $warning);
        }

        return $list;
    }

    /** @return array<int, list<string>> titres des épreuves de l'enseignant, par liste */
    private function examsByList(User $user): array
    {
        $usedBy = [];
        foreach ($this->exams->findBy(['owner' => $user], ['title' => 'ASC']) as $exam) {
            $listId = $exam->getStudentList()?->getId();
            if (null !== $listId) {
                $usedBy[$listId][] = $exam->getTitle();
            }
        }

        return $usedBy;
    }

    private function find(User $user, int $id): StudentList
    {
        return $this->lists->findOneBy(['id' => $id, 'owner' => $user])
            ?? throw new NotFoundHttpException('Liste d\'élèves introuvable.');
    }
}
