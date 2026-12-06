<?php

declare(strict_types=1);

namespace App\Controller;

use App\Demo\DemoData;
use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamSlugger;
use App\Exam\ExamStep;
use App\Exam\InvalidSubjectException;
use App\Exam\SubjectMapper;
use App\Form\ExamFormType;
use App\Form\ImportFormType;
use App\Form\LayoutFormType;
use App\Format\SubjectFormat;
use App\Format\SubjectImporter;
use App\Format\TicklyText;
use App\Repository\ExamRepository;
use App\Typst\TypstRenderer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Les épreuves d'un enseignant et les sept étapes d'une épreuve.
 *
 * Questions et mise en page sont enregistrées ; les étapes suivantes (impression,
 * scans, vérification, identification, notes) montrent encore des données d'exemple.
 */
#[Route('/epreuves')]
final class ExamController extends AbstractController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly EntityManagerInterface $entityManager,
        private readonly SubjectMapper $subjectMapper,
        private readonly DemoData $demo,
    ) {
    }

    #[Route('', name: 'app_exam_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('exam/index.html.twig', [
            'exams' => $this->exams->findByOwner($user),
        ]);
    }

    #[Route('/nouvelle', name: 'app_exam_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user, ExamSlugger $slugger): Response
    {
        $exam = new Exam($user);
        $form = $this->createForm(ExamFormType::class, $exam, ['with_editor_mode' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $slugger->assign($exam);
            $this->entityManager->persist($exam);
            $this->entityManager->flush();
            $this->addFlash('ok', \sprintf('Épreuve « %s » créée. Écrivez maintenant les questions.', $exam->getTitle()));

            $mode = $form->get('editorMode')->getData();

            return $this->redirectToRoute('app_exam_questions', [
                'slug' => $exam->getSlug(),
                'mode' => \is_string($mode) && 'form' !== $mode ? $mode : null,
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/new.html.twig', [
            'form' => $form,
            'modes' => ExamFormType::EDITOR_MODES,
        ]);
    }

    #[Route('/{slug}/modifier', name: 'app_exam_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $form = $this->createForm(ExamFormType::class, $exam);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('ok', 'Épreuve enregistrée.');

            return $this->redirectToRoute($exam->currentStep()->route(), ['slug' => $exam->getSlug()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/edit.html.twig', [
            'exam' => $exam,
            'form' => $form,
        ]);
    }

    #[Route('/{slug}/supprimer', name: 'app_exam_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete-exam-'.$exam->getId(), $request->request->getString('_token'))) {
                $this->addFlash('warn', 'La demande a expiré. Confirmez à nouveau la suppression.');

                return $this->redirectToRoute('app_exam_delete', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }
            $this->entityManager->remove($exam);
            $this->entityManager->flush();
            $this->addFlash('ok', \sprintf('Épreuve « %s » supprimée.', $exam->getTitle()));

            return $this->redirectToRoute('app_exam_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/delete.html.twig', ['exam' => $exam]);
    }

    #[Route('/{slug}/questions', name: 'app_exam_questions', methods: ['GET'])]
    public function questions(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $mode = $request->query->getString('mode');

        return $this->step($exam, ExamStep::Questions, [
            'subject' => $this->subjectMapper->toArray($exam),
            'mode' => \array_key_exists($mode, ExamFormType::EDITOR_MODES) ? $mode : 'form',
        ]);
    }

    /**
     * Enregistrement du sujet par l'éditeur (JSON). Le jeton CSRF arrive dans l'en-tête X-CSRF-Token.
     */
    #[Route('/{slug}/sujet', name: 'app_exam_subject_save', methods: ['PUT'], format: 'json')]
    public function saveSubject(Request $request, #[CurrentUser] User $user, string $slug): JsonResponse
    {
        $exam = $this->find($user, $slug);

        if (!$this->isCsrfTokenValid('subject-'.$exam->getId(), (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'La session a expiré. Rechargez la page pour continuer : vos dernières modifications ne sont pas enregistrées.'], Response::HTTP_FORBIDDEN);
        }

        try {
            $payload = json_decode($request->getContent(), true, 64, \JSON_THROW_ON_ERROR);
            $this->subjectMapper->replace($exam, \is_array($payload) ? ($payload['items'] ?? null) : null);
        } catch (\JsonException) {
            return $this->json(['error' => 'Le sujet reçu est illisible.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (InvalidSubjectException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ([] !== $exam->getQuestions()) {
            $exam->completeStep(ExamStep::Questions);
        }
        $exam->touch();
        $this->entityManager->flush();

        return $this->json([
            'questions' => \count($exam->getQuestions()),
            'totalPoints' => $exam->getTotalPoints(),
        ]);
    }

    /** Import d'un sujet écrit ailleurs : format Tickly, AMC-TXT ou GIFT. */
    #[Route('/{slug}/importer', name: 'app_exam_import', methods: ['GET', 'POST'])]
    public function import(Request $request, #[CurrentUser] User $user, string $slug, SubjectImporter $importer): Response
    {
        $exam = $this->find($user, $slug);
        $form = $this->createForm(ImportFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{file: ?UploadedFile, source: string, format: string, placement: string} $data */
            $data = $form->getData();
            $text = null !== $data['file'] ? (string) file_get_contents($data['file']->getPathname()) : $data['source'];

            if (!mb_check_encoding($text, 'UTF-8')) {
                $form->get('file')->addError(new FormError('Ce fichier n\'est pas un texte lisible (UTF-8). Enregistrez-le en texte UTF-8, puis réessayez.'));
            } else {
                $result = $importer->import($text, SubjectFormat::tryFrom($data['format']));
                $items = 'replace' === $data['placement'] ? $result->items : [...$this->subjectMapper->toArray($exam), ...$result->items];

                if (0 === $result->questionCount()) {
                    $form->get('source')->addError(new FormError('Aucune question reconnue. Vérifiez le format choisi.'));
                } else {
                    try {
                        $this->subjectMapper->replace($exam, $items);
                        $exam->completeStep(ExamStep::Questions);
                        $exam->touch();
                        $this->entityManager->flush();
                        $plural = $result->questionCount() > 1 ? 's' : '';
                        $this->addFlash('ok', \sprintf('%d question%s importée%s.', $result->questionCount(), $plural, $plural));
                        foreach ($result->warnings as $warning) {
                            $this->addFlash('warn', $warning);
                        }

                        return $this->redirectToRoute('app_exam_questions', ['slug' => $slug], Response::HTTP_SEE_OTHER);
                    } catch (InvalidSubjectException $e) {
                        $form->get('source')->addError(new FormError($e->getMessage()));
                    }
                }
            }
        }

        return $this->render('exam/import.html.twig', [
            'exam' => $exam,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Le sujet au format texte Tickly, à garder ou à reprendre ailleurs. */
    #[Route('/{slug}/sujet.txt', name: 'app_exam_export_text', methods: ['GET'])]
    public function exportText(#[CurrentUser] User $user, string $slug, TicklyText $format): Response
    {
        $exam = $this->find($user, $slug);

        return new Response($format->serialize($this->subjectMapper->toArray($exam))."\n", Response::HTTP_OK, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $exam->getSlug().'.txt'),
        ]);
    }

    #[Route('/{slug}/mise-en-page', name: 'app_exam_mise_en_page', methods: ['GET', 'POST'])]
    public function layout(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $form = $this->createForm(LayoutFormType::class, $exam);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ([] !== $exam->getQuestions()) {
                $exam->completeStep(ExamStep::Layout);
            }
            $this->entityManager->flush();
            $this->addFlash('ok', 'Réglages enregistrés.');

            return $this->redirectToRoute('app_exam_mise_en_page', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        return $this->step($exam, ExamStep::Layout, [
            'subject' => $this->subjectMapper->toArray($exam),
            'form' => $form,
        ]);
    }

    #[Route('/{slug}/impression', name: 'app_exam_impression', methods: ['GET'])]
    public function print(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);

        return $this->step($exam, ExamStep::Print, [
            'generated' => $request->query->getBoolean('genere'),
            'totalPoints' => $exam->getTotalPoints(),
        ]);
    }

    /** Copie d'exemple rendue par Typst (maquette validée de templates/typst/copie.typ). */
    #[Route('/{slug}/impression/copie-exemple.pdf', name: 'app_exam_sample_copy', methods: ['GET'])]
    public function sampleCopy(#[CurrentUser] User $user, string $slug, TypstRenderer $renderer): Response
    {
        $this->find($user, $slug);
        if (!$renderer->isAvailable()) {
            throw new ServiceUnavailableHttpException(null, 'Typst n\'est pas installé sur ce serveur : lancez Tickly avec Docker Compose.');
        }

        return new Response($renderer->render('copie.typ'), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, 'copie-exemple.pdf'),
        ]);
    }

    #[Route('/{slug}/scans', name: 'app_exam_scans', methods: ['GET'])]
    public function scans(#[CurrentUser] User $user, string $slug): Response
    {
        return $this->step($this->find($user, $slug), ExamStep::Scans, [
            'casesToCheck' => \count($this->demo->verificationCases()),
        ]);
    }

    #[Route('/{slug}/verification', name: 'app_exam_verification', methods: ['GET'])]
    public function verification(#[CurrentUser] User $user, string $slug): Response
    {
        return $this->step($this->find($user, $slug), ExamStep::Verification, [
            'cases' => $this->demo->verificationCases(),
            'questions' => $this->demo->questions(),
        ]);
    }

    #[Route('/{slug}/identification', name: 'app_exam_identification', methods: ['GET'])]
    public function identification(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $filter = $request->query->getString('filtre', 'tout');
        if (!\in_array($filter, ['tout', 'controle', 'main', 'absents'], true)) {
            $filter = 'tout';
        }
        $resolved = $request->query->getBoolean('conflit-regle');

        $copies = $this->demo->copies();
        if ($resolved) {
            foreach ($copies as $i => $copy) {
                if ('conflict' === $copy['mode']) {
                    $copies[$i]['mode'] = 'manual';
                }
            }
        }

        $absent = $this->demo->absentStudents();
        if ($resolved) {
            $absent = array_values(array_filter($absent, static fn (array $s): bool => '22134229' !== $s['num']));
        }

        $count = static fn (callable $keep): int => \count(array_filter($copies, $keep));
        $counts = [
            'tout' => \count($copies),
            'controle' => $count(static fn (array $c): bool => 'auto' !== $c['mode']),
            'main' => $count(static fn (array $c): bool => 'manual' === $c['mode']),
            'absents' => \count($absent),
        ];

        $visible = match ($filter) {
            'controle' => array_filter($copies, static fn (array $c): bool => 'auto' !== $c['mode']),
            'main' => array_filter($copies, static fn (array $c): bool => 'manual' === $c['mode']),
            default => $copies,
        };

        return $this->step($exam, ExamStep::Identification, [
            'filter' => $filter,
            'resolved' => $resolved,
            'copies' => array_values($visible),
            'conflict' => $resolved ? null : array_values(array_filter($copies, static fn (array $c): bool => 'conflict' === $c['mode']))[0] ?? null,
            'absent' => $absent,
            'counts' => $counts,
            'autoCount' => $count(static fn (array $c): bool => 'auto' === $c['mode']),
        ]);
    }

    #[Route('/{slug}/notes', name: 'app_exam_notes', methods: ['GET'])]
    public function grades(#[CurrentUser] User $user, string $slug): Response
    {
        return $this->step($this->find($user, $slug), ExamStep::Grades, [
            'students' => $this->demo->students(),
            'questions' => $this->demo->questions(),
            'stats' => $this->demo->gradeStats(),
            'totalPoints' => $this->demo->totalPoints(),
            'subject' => $this->demo->subject(),
        ]);
    }

    private function find(User $user, string $slug): Exam
    {
        return $this->exams->findOneByOwnerAndSlug($user, $slug)
            ?? throw $this->createNotFoundException(\sprintf('Épreuve « %s » introuvable.', $slug));
    }

    /** @param array<string, mixed> $parameters */
    private function step(Exam $exam, ExamStep $step, array $parameters = []): Response
    {
        return $this->render(\sprintf('exam/step/%s.html.twig', $step->value), [
            'exam' => $exam,
            'step' => $step,
            'steps' => ExamStep::cases(),
            // Étapes pas encore branchées sur la base : données d'exemple, signalées à l'écran
            'sampleData' => $step->index() > ExamStep::Layout->index(),
            'studentCount' => \count($this->demo->students()),
        ] + $parameters);
    }
}
