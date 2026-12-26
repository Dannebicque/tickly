<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\AssistantAuthorization;
use App\Assistant\OAuthError;
use App\Entity\User;
use App\Repository\AssistantAccessRepository;
use App\Repository\QuestionProposalRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Assistants IA, côté enseignant : donner un accès, voir ceux qui sont donnés, en retirer un.
 */
final class AssistantController extends AbstractController
{
    public function __construct(
        private readonly AssistantAuthorization $authorization,
        private readonly AssistantAccessRepository $accesses,
    ) {
    }

    #[Route('/compte/assistants', name: 'app_assistant_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, QuestionProposalRepository $proposals): Response
    {
        return $this->render('assistant/index.html.twig', [
            'accesses' => $this->accesses->activeOf($user),
            'proposals' => $proposals->ofOwner($user),
            'server_url' => $this->generateUrl('app_mcp', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    #[Route('/compte/assistants/{id}/retirer', name: 'app_assistant_revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revoke(Request $request, #[CurrentUser] User $user, int $id): Response
    {
        $access = $this->accesses->findOneBy(['id' => $id, 'user' => $user]);
        if (!$this->isCsrfTokenValid('revoke-assistant', $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Retirer l\'accès ».');
        } elseif (null !== $access) {
            $name = $access->getClient()->getName();
            $this->authorization->revoke($access);
            $this->addFlash('ok', \sprintf('« %s » n\'a plus accès à votre compte. Les questions déjà proposées restent à relire.', $name));
        }

        return $this->redirectToRoute('app_assistant_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * Un assistant demande l'accès : l'enseignant, connecté, accepte ou refuse.
     * Une demande mal formée est expliquée ici, sans renvoyer personne vers une adresse non vérifiée.
     */
    #[Route('/oauth/autoriser', name: 'app_assistant_authorize', methods: ['GET', 'POST'])]
    public function authorize(Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $demand = $this->authorization->authorizationRequest(
                $request->query->all(),
                $this->generateUrl('app_mcp', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            );
        } catch (OAuthError $e) {
            return $this->protect($this->render('assistant/refused.html.twig', ['reason' => $e->getMessage()], new Response(status: Response::HTTP_BAD_REQUEST)));
        }

        $expired = false;
        if ($request->isMethod('POST')) {
            if ($this->isCsrfTokenValid('authorize-assistant', $request->request->getString('_token'))) {
                $allowed = 'oui' === $request->request->getString('decision');
                $url = $demand->returnUrl([
                    ...($allowed ? ['code' => $this->authorization->approve($user, $demand)] : ['error' => 'access_denied']),
                    'iss' => rtrim($this->generateUrl('app_home', referenceType: UrlGeneratorInterface::ABSOLUTE_URL), '/'),
                ]);

                // Page de retour plutôt qu'une redirection : la CSP (form-action 'self') interdit
                // qu'un formulaire de Tickly mène à un autre site.
                return $this->protect($this->render('assistant/return.html.twig', ['demand' => $demand, 'url' => $url, 'allowed' => $allowed]));
            }
            $expired = true;
        }

        return $this->protect($this->render('assistant/authorize.html.twig', ['demand' => $demand, 'expired' => $expired]));
    }

    /** Ni en cache, ni dans le cadre d'un autre site (clic détourné). */
    private function protect(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
