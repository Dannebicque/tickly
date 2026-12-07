<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\EmailVerification;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Confirmation de l'adresse e-mail : lien reçu, et nouvel envoi depuis l'application.
 */
final class EmailVerificationController extends AbstractController
{
    private const string SESSION_LAST_SENT = 'email_verification_sent_at';
    /** Pas plus d'un envoi par session dans ce délai. */
    private const int RESEND_DELAY_SECONDS = 120;

    public function __construct(private readonly EmailVerification $verification)
    {
    }

    /** Lien reçu par e-mail : public, la signature suffit (le lien peut s'ouvrir sur un autre appareil). */
    #[Route('/verifier-adresse/{id<\d+>}', name: 'app_email_verify', methods: ['GET'])]
    public function verify(Request $request, int $id, UserRepository $users, EntityManagerInterface $entityManager): Response
    {
        $user = $users->find($id);
        if (null === $user || !$this->verification->accepts($request, $user)) {
            return $this->render('security/email_verify.html.twig', [], new Response(status: Response::HTTP_GONE));
        }

        $user->markEmailVerified();
        $entityManager->flush();
        $this->addFlash('ok', \sprintf('Votre adresse %s est confirmée. Merci !', $user->getEmail()));

        return $this->redirectToRoute(null !== $this->getUser() ? 'app_exam_index' : 'app_login', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/compte/confirmer-adresse', name: 'app_email_verify_resend', methods: ['POST'])]
    public function resend(Request $request, #[CurrentUser] User $user): Response
    {
        $back = $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        if (!$this->isCsrfTokenValid('email-verify-resend', $request->request->getString('_token'))) {
            $this->addFlash('warn', 'La demande a expiré. Cliquez à nouveau sur « Renvoyer le lien ».');

            return $back;
        }
        if ($user->isEmailVerified()) {
            return $back;
        }
        $session = $request->getSession();
        $last = $session->get(self::SESSION_LAST_SENT);
        if (\is_int($last) && time() - $last < self::RESEND_DELAY_SECONDS) {
            $this->addFlash('warn', 'Un lien vient de partir. Patientez deux minutes avant d\'en demander un autre, et pensez à regarder dans les indésirables.');

            return $back;
        }

        if ($this->verification->send($user)) {
            $session->set(self::SESSION_LAST_SENT, time());
            $this->addFlash('ok', \sprintf('Un nouveau lien est parti vers %s.', $user->getEmail()));
        } else {
            $this->addFlash('error', 'L\'e-mail n\'a pas pu partir. Réessayez dans quelques minutes.');
        }

        return $back;
    }
}
