<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamStep;
use App\Identification\ExamIdentifier;
use App\Repository\ExamRepository;
use App\Repository\StudentListRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Étape Identification : choix de la liste d'élèves, élève de chaque copie, absences, validation.
 * L'écran de l'étape lui-même est rendu par ExamController (ligne d'étapes commune).
 */
#[Route('/epreuves/{slug}/identification')]
final class IdentificationController extends AbstractController
{
    /** Motifs d'absence proposés pour un élève sans copie. */
    public const array ABSENCE_REASONS = ['absent' => 'Absent', 'excused' => 'Absent justifié'];

    public function __construct(
        private readonly ExamRepository $exams,
        private readonly ExamIdentifier $identifier,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/liste', name: 'app_exam_identification_list', methods: ['POST'])]
    public function chooseList(Request $request, #[CurrentUser] User $user, string $slug, StudentListRepository $lists): Response
    {
        $exam = $this->find($user, $slug);
        if ($this->expired($request, $exam)) {
            return $this->back($slug);
        }
        $list = $lists->findOneBy(['id' => $request->request->getInt('list'), 'owner' => $user]);
        if (null === $list) {
            $this->addFlash('warn', 'Choisissez une liste d\'élèves.');

            return $this->back($slug);
        }
        $exam->setStudentList($list);
        $this->entityManager->flush();
        $this->addFlash('ok', \sprintf('Liste « %s » rattachée à l\'épreuve.', $list->getName()));

        return $this->back($slug);
    }

    #[Route('/copies/{copy<\d+>}', name: 'app_exam_identification_copy', methods: ['GET', 'POST'])]
    public function copy(Request $request, #[CurrentUser] User $user, string $slug, int $copy): Response
    {
        $exam = $this->find($user, $slug);
        $result = $this->identifier->identify($exam);
        $identity = $result['identification']->copies[$copy] ?? null;
        if (null === $result || null === $identity) {
            throw $this->createNotFoundException('Copie introuvable dans les scans de l\'épreuve.');
        }

        if ($request->isMethod('POST')) {
            if ($this->expired($request, $exam)) {
                return $this->redirectToRoute('app_exam_identification_copy', ['slug' => $slug, 'copy' => $copy], Response::HTTP_SEE_OTHER);
            }
            $choice = $request->request->getString('student');
            $students = $exam->getStudentList()?->getStudents() ?? [];
            $student = null;
            foreach ($students as $candidate) {
                if ((string) $candidate->getId() === $choice) {
                    $student = $candidate;
                }
            }

            if ('auto' === $choice) {
                $exam->unassignCopy($copy);
                $message = \sprintf('La copie %d est rendue au numéro lu.', $copy);
            } elseif ('ignore' === $choice) {
                $exam->assignCopy($copy, null);
                $message = \sprintf('La copie %d est écartée : elle ne compte pour aucun élève.', $copy);
            } elseif (null !== $student) {
                $exam->assignCopy($copy, $student->getId());
                $message = \sprintf('La copie %d est associée à %s.', $copy, $student->getFullName());
            } else {
                $this->addFlash('warn', 'Choisissez un élève dans la liste.');

                return $this->redirectToRoute('app_exam_identification_copy', ['slug' => $slug, 'copy' => $copy], Response::HTTP_SEE_OTHER);
            }
            $this->entityManager->flush();
            $this->addFlash('ok', $message);

            return $this->back($slug, $request->request->getString('filtre'));
        }

        return $this->render('exam/identification_copy.html.twig', [
            'exam' => $exam,
            'identity' => $identity,
            'sheet' => $result['sheets'][$copy],
            'identification' => $result['identification'],
            'filter' => $request->query->getString('filtre'),
        ]);
    }

    #[Route('/absences', name: 'app_exam_identification_absences', methods: ['POST'])]
    public function absences(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if ($this->expired($request, $exam)) {
            return $this->back($slug, 'sans-copie');
        }
        foreach ($request->request->all('absences') as $studentId => $reason) {
            if (\is_string($reason) && isset(self::ABSENCE_REASONS[$reason])) {
                $exam->setAbsence((int) $studentId, $reason);
            }
        }
        $this->entityManager->flush();
        $this->addFlash('ok', 'Absences enregistrées.');

        return $this->back($slug, 'sans-copie');
    }

    #[Route('/valider', name: 'app_exam_identification_validate', methods: ['POST'])]
    public function validate(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if ($this->expired($request, $exam)) {
            return $this->back($slug);
        }
        $pending = $this->identifier->identify($exam)['identification'] ?? null;
        if (null === $pending || $pending->pendingCount() > 0) {
            $this->addFlash('warn', null === $pending
                ? 'Rattachez d\'abord une liste d\'élèves à l\'épreuve.'
                : \sprintf('Il reste %d copie%s à identifier.', $pending->pendingCount(), $pending->pendingCount() > 1 ? 's' : ''));

            return $this->back($slug);
        }
        $exam->completeStep(ExamStep::Identification);
        $this->entityManager->flush();

        return $this->redirectToRoute('app_exam_notes', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    private function expired(Request $request, Exam $exam): bool
    {
        if ($this->isCsrfTokenValid('identification-'.$exam->getId(), $request->request->getString('_token'))) {
            return false;
        }
        $this->addFlash('warn', 'La page a expiré. Recommencez.');

        return true;
    }

    private function back(string $slug, string $filter = ''): Response
    {
        $filter = \in_array($filter, ['a-regler', 'main', 'sans-copie'], true) ? $filter : null;

        return $this->redirectToRoute('app_exam_identification', ['slug' => $slug, 'filtre' => $filter], Response::HTTP_SEE_OTHER);
    }

    private function find(User $user, string $slug): Exam
    {
        return $this->exams->findOneByOwnerAndSlug($user, $slug)
            ?? throw $this->createNotFoundException(\sprintf('Épreuve « %s » introuvable.', $slug));
    }
}
