<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\ProposalReview;
use App\Entity\QuestionProposal;
use App\Entity\User;
use App\Exam\ExamLock;
use App\Exam\InvalidSubjectException;
use App\Repository\ExamRepository;
use App\Repository\QuestionProposalRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Relire les questions proposées par un assistant IA, puis ajouter celles qu'on garde ou tout écarter.
 */
#[Route('/epreuves/{slug}/propositions/{id}', requirements: ['id' => '\d+'])]
final class QuestionProposalController extends AbstractController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly QuestionProposalRepository $proposals,
        private readonly ProposalReview $review,
        private readonly ExamLock $lock,
    ) {
    }

    #[Route('', name: 'app_proposal_show', methods: ['GET', 'POST'])]
    public function show(Request $request, #[CurrentUser] User $user, string $slug, int $id): Response
    {
        $proposal = $this->find($user, $slug, $id);
        if (null === $proposal) {
            return $this->gone($user, $slug);
        }

        $error = null;
        $kept = null;
        if ($request->isMethod('POST')) {
            $values = $request->request->all()['garder'] ?? [];
            $kept = array_values(array_map(intval(...), \is_array($values) ? array_filter($values, is_numeric(...)) : []));
            if (!$this->isCsrfTokenValid('review-proposal', $request->request->getString('_token'))) {
                $error = 'La demande a expiré. Vérifiez vos choix, puis envoyez-les à nouveau.';
            } elseif ([] === $kept) {
                $error = 'Cochez au moins une question à ajouter, ou écartez la proposition.';
            } else {
                try {
                    $count = $this->review->add($proposal, $kept, $user);
                    if ($count > 0) {
                        $this->addFlash('ok', \sprintf('%d question%s ajoutée%2$s à la fin du sujet. Vous pouvez encore les modifier ici.', $count, $count > 1 ? 's' : ''));
                    }

                    return $this->redirectToRoute('app_exam_questions', ['slug' => $slug], Response::HTTP_SEE_OTHER);
                } catch (InvalidSubjectException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return $this->render('assistant/proposal.html.twig', [
            'exam' => $proposal->getExam(),
            'proposal' => $proposal,
            'lock' => $this->lock,
            'error' => $error,
            'kept' => $kept,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/ecarter', name: 'app_proposal_dismiss', methods: ['POST'])]
    public function dismiss(Request $request, #[CurrentUser] User $user, string $slug, int $id): Response
    {
        $proposal = $this->find($user, $slug, $id);
        if (null === $proposal) {
            return $this->gone($user, $slug);
        }
        if (!$this->isCsrfTokenValid('review-proposal', $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Écarter la proposition ».');

            return $this->redirectToRoute('app_proposal_show', ['slug' => $slug, 'id' => $id], Response::HTTP_SEE_OTHER);
        }
        $this->review->dismiss($proposal);
        $this->addFlash('ok', 'Proposition écartée. Votre sujet n\'a pas changé.');

        return $this->redirectToRoute('app_exam_questions', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    private function find(User $user, string $slug, int $id): ?QuestionProposal
    {
        $exam = $this->exams->findOneByOwnerAndSlug($user, $slug);

        return null === $exam ? null : $this->proposals->findOneBy(['id' => $id, 'exam' => $exam]);
    }

    /** Le lien donné par l'assistant peut être rouvert après coup : retour au sujet, plutôt qu'une page introuvable. */
    private function gone(User $user, string $slug): Response
    {
        if (null === $this->exams->findOneByOwnerAndSlug($user, $slug)) {
            throw $this->createNotFoundException('Épreuve introuvable.');
        }
        $this->addFlash('info', 'Cette proposition n\'est plus à relire : ses questions ont été ajoutées ou écartées.');

        return $this->redirectToRoute('app_exam_questions', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }
}
