<?php

declare(strict_types=1);

namespace App\Controller;

use App\Demo\DemoData;
use App\Exam\ExamStep;
use App\Typst\TypstRenderer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Maquettes navigables : la liste des épreuves et les sept étapes d'une épreuve.
 * Toutes les données viennent de DemoData ; aucune n'est enregistrée.
 */
#[Route('/epreuves')]
final class ExamController extends AbstractController
{
    public function __construct(private readonly DemoData $demo)
    {
    }

    #[Route('', name: 'app_exam_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('exam/index.html.twig', [
            'exams' => $this->demo->exams(),
        ]);
    }

    #[Route('/nouvelle', name: 'app_exam_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $title = trim($request->request->getString('title'));
        $errors = [];

        if ($request->isMethod('POST')) {
            if ('' === $title) {
                $errors['title'] = "Indiquez un titre pour l'épreuve.";
            } else {
                $this->addFlash('ok', \sprintf('Épreuve « %s » créée. Dans cette maquette, vous arrivez sur une épreuve d\'exemple.', $title));

                return $this->redirectToRoute('app_exam_questions', ['slug' => 'thermo'], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('exam/new.html.twig', [
            'title' => $title,
            'errors' => $errors,
            'studentLists' => $this->demo->studentLists(),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/{slug}/questions', name: 'app_exam_questions', methods: ['GET'])]
    public function questions(string $slug): Response
    {
        return $this->step($slug, ExamStep::Questions, [
            'subject' => $this->demo->subject(),
        ]);
    }

    #[Route('/{slug}/mise-en-page', name: 'app_exam_mise_en_page', methods: ['GET'])]
    public function layout(string $slug): Response
    {
        return $this->step($slug, ExamStep::Layout, [
            'subject' => $this->demo->subject(),
        ]);
    }

    #[Route('/{slug}/impression', name: 'app_exam_impression', methods: ['GET'])]
    public function print(string $slug, Request $request): Response
    {
        return $this->step($slug, ExamStep::Print, [
            'generated' => $request->query->getBoolean('genere'),
            'totalPoints' => $this->demo->totalPoints(),
        ]);
    }

    /** Copie d'exemple rendue par Typst (maquette validée de templates/typst/copie.typ). */
    #[Route('/{slug}/impression/copie-exemple.pdf', name: 'app_exam_sample_copy', methods: ['GET'])]
    public function sampleCopy(string $slug, TypstRenderer $renderer): Response
    {
        $this->demo->exam($slug);
        if (!$renderer->isAvailable()) {
            throw new ServiceUnavailableHttpException(null, 'Typst n\'est pas installé sur ce serveur : lancez Tickly avec Docker Compose.');
        }

        return new Response($renderer->render('copie.typ'), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, 'copie-exemple.pdf'),
        ]);
    }

    #[Route('/{slug}/scans', name: 'app_exam_scans', methods: ['GET'])]
    public function scans(string $slug): Response
    {
        return $this->step($slug, ExamStep::Scans, [
            'casesToCheck' => \count($this->demo->verificationCases()),
        ]);
    }

    #[Route('/{slug}/verification', name: 'app_exam_verification', methods: ['GET'])]
    public function verification(string $slug): Response
    {
        return $this->step($slug, ExamStep::Verification, [
            'cases' => $this->demo->verificationCases(),
            'questions' => $this->demo->questions(),
        ]);
    }

    #[Route('/{slug}/identification', name: 'app_exam_identification', methods: ['GET'])]
    public function identification(string $slug, Request $request): Response
    {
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

        return $this->step($slug, ExamStep::Identification, [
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
    public function grades(string $slug): Response
    {
        return $this->step($slug, ExamStep::Grades, [
            'students' => $this->demo->students(),
            'questions' => $this->demo->questions(),
            'stats' => $this->demo->gradeStats(),
            'totalPoints' => $this->demo->totalPoints(),
            'subject' => $this->demo->subject(),
        ]);
    }

    /** @param array<string, mixed> $parameters */
    private function step(string $slug, ExamStep $step, array $parameters = []): Response
    {
        return $this->render(\sprintf('exam/step/%s.html.twig', $step->value), [
            'exam' => $this->demo->exam($slug),
            'step' => $step,
            'steps' => ExamStep::cases(),
        ] + $parameters);
    }
}
