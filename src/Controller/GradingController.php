<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exam;
use App\Entity\GradingVersion;
use App\Entity\User;
use App\Form\GradingFormType;
use App\Grading\ExamScoring;
use App\Grading\GradingSettings;
use App\Grading\GradingTrials;
use App\Repository\ExamRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Ajuster le barème une fois les copies corrigées : essayer des réglages sur les vraies copies, comparer
 * les notes, puis enregistrer ou abandonner. Un barème remplacé reste disponible.
 */
#[Route('/epreuves/{slug}/notes/bareme')]
final class GradingController extends AbstractController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly GradingTrials $trials,
    ) {
    }

    /**
     * « Essayer » garde les réglages en session et revient ici : la comparaison est un cadre Turbo,
     * rechargé seul quand un réglage change ; sans JavaScript, toute la page se recharge.
     */
    #[Route('', name: 'app_exam_grading', methods: ['GET', 'POST'])]
    public function adjust(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        $settings = $this->trials->current($exam) ?? GradingSettings::fromExam($exam);
        $base = $this->trials->base($exam);

        $form = $this->createForm(GradingFormType::class, $settings, ['questions' => $exam->getQuestions(), 'base' => $base]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->get('base')->getData() !== $base) {
            // Corrigé ou barème modifié dans un autre onglet : ne pas l'écraser sans le montrer
            $form->addError(new FormError('Le sujet ou le barème a changé depuis l\'ouverture de cette page. Rechargez-la avant de continuer.'));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $save = $form->get('save');
            if ($save instanceof ClickableInterface && $save->isClicked()) {
                $this->addFlash('ok', $this->trials->save($exam, $settings)
                    ? 'Barème enregistré : les notes sont recalculées. L\'ancien barème reste disponible dans « Ajuster le barème ».'
                    : 'Ce barème est déjà celui de l\'épreuve : les notes ne changent pas.');

                return $this->redirectToRoute('app_exam_notes', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }
            $this->trials->keep($exam, $settings);

            return $this->back($slug);
        }

        // Formulaire refusé : $settings porte des valeurs refusées, la comparaison reste celle du dernier essai
        $trial = $this->trials->current($exam);
        $compared = $trial ?? GradingSettings::fromExam($exam);
        $comparison = $this->trials->compare($exam, $compared);
        if (null === $comparison || [] === $comparison->before->present()) {
            $this->addFlash('warn', 'Le barème s\'ajuste une fois des copies rapprochées des élèves.');

            return $this->redirectToRoute('app_exam_notes', ['slug' => $slug], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exam/grading.html.twig', [
            'exam' => $exam,
            'form' => $form,
            'errors' => self::errors($form),
            'settings' => $settings,
            'trying' => null !== $trial,
            'comparison' => $comparison,
            'problems' => $this->problems($exam, $compared),
            'versions' => $this->trials->history($exam),
        ]);
    }

    #[Route('/abandonner', name: 'app_exam_grading_reset', methods: ['POST'])]
    public function reset(Request $request, #[CurrentUser] User $user, string $slug): Response
    {
        $exam = $this->find($user, $slug);
        if ($this->valid($request, $exam)) {
            $this->trials->forget($exam);
            $this->addFlash('ok', 'Essai abandonné : vous retrouvez le barème enregistré.');
        }

        return $this->back($slug);
    }

    /** Reprend un barème précédent comme essai : rien n'est enregistré avant de l'avoir comparé. */
    #[Route('/versions/{id<\d+>}', name: 'app_exam_grading_version', methods: ['POST'])]
    public function restore(Request $request, #[CurrentUser] User $user, string $slug, int $id): Response
    {
        $exam = $this->find($user, $slug);
        $versions = array_filter($this->trials->history($exam), static fn (GradingVersion $v): bool => $v->getId() === $id);
        $version = array_shift($versions) ?? throw $this->createNotFoundException('Barème précédent introuvable pour cette épreuve.');
        if ($this->valid($request, $exam)) {
            $this->trials->keep($exam, GradingSettings::fromArray($version->getSettings()));
            $this->addFlash('ok', 'Barème précédent repris à l\'essai : comparez les notes, puis enregistrez pour y revenir.');
        }

        return $this->back($slug);
    }

    /** @return list<string> barèmes illisibles ou points inattendus, avec les réglages à l'essai */
    private function problems(Exam $exam, GradingSettings $settings): array
    {
        $saved = GradingSettings::fromExam($exam);
        try {
            $settings->applyTo($exam);

            return (new ExamScoring($exam))->problems();
        } finally {
            $saved->applyTo($exam);
        }
    }

    /**
     * Toutes les erreurs, celles des questions comprises, avec l'identifiant de leur champ.
     *
     * @param FormInterface<mixed> $form
     *
     * @return list<array{id: string|null, message: string}>
     */
    private static function errors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $names = [];
            $prefix = '';
            for ($field = $error->getOrigin(); null !== $field; $field = $field->getParent()) {
                array_unshift($names, $field->getName());
            }
            if ('questions' === ($names[1] ?? null) && isset($names[2])) {
                $prefix = \sprintf('Question %d : ', (int) $names[2] + 1);
            }
            $errors[] = ['id' => \count($names) > 1 ? implode('_', $names) : null, 'message' => $prefix.$error->getMessage()];
        }

        return $errors;
    }

    private function valid(Request $request, Exam $exam): bool
    {
        if ($this->isCsrfTokenValid('grading-'.$exam->getId(), $request->request->getString('_token'))) {
            return true;
        }
        $this->addFlash('warn', 'La page a expiré. Recommencez.');

        return false;
    }

    private function back(string $slug): Response
    {
        return $this->redirectToRoute('app_exam_grading', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    private function find(User $user, string $slug): Exam
    {
        return $this->exams->findOneByOwnerAndSlug($user, $slug)
            ?? throw $this->createNotFoundException(\sprintf('Épreuve « %s » introuvable.', $slug));
    }
}
