<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\PasswordReset;
use App\Assistant\AssistantAuthorization;
use App\Form\NewPasswordFormType;
use App\Form\PasswordResetRequestFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Mot de passe oublié : demande du lien, puis choix du nouveau mot de passe.
 */
final class PasswordResetController extends AbstractController
{
    private const string SESSION_TOKEN = 'password_reset_token';

    public function __construct(private readonly PasswordReset $passwordReset)
    {
    }

    #[Route('/mot-de-passe-oublie', name: 'app_password_forgotten', methods: ['GET', 'POST'])]
    public function forgotten(Request $request): Response
    {
        $form = $this->createForm(PasswordResetRequestFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $email */
            $email = $form->get('email')->getData();
            $this->passwordReset->request($email);
            // Même message qu'un compte existe ou non
            $this->addFlash('ok', \sprintf('Si un compte existe pour %s, un e-mail vient de partir avec un lien valable %d minutes. Pensez à regarder dans les indésirables.', $email, PasswordReset::LIFETIME_MINUTES));

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/password_forgotten.html.twig', ['form' => $form]);
    }

    /** Lien reçu par e-mail : le jeton passe en session pour ne pas rester dans l'adresse (historique, Referer). */
    #[Route('/mot-de-passe/lien/{token}', name: 'app_password_reset_link', methods: ['GET'])]
    public function link(Request $request, string $token): Response
    {
        $request->getSession()->set(self::SESSION_TOKEN, $token);

        return $this->redirectToRoute('app_password_reset');
    }

    #[Route('/mot-de-passe/nouveau', name: 'app_password_reset', methods: ['GET', 'POST'])]
    public function reset(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $entityManager, AssistantAuthorization $assistants): Response
    {
        $session = $request->getSession();
        $token = $session->get(self::SESSION_TOKEN);
        $user = \is_string($token) ? $this->passwordReset->find($token) : null;
        if (null === $user) {
            return $this->render('security/password_reset.html.twig', ['form' => null], new Response(status: Response::HTTP_GONE));
        }

        $form = $this->createForm(NewPasswordFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();
            $user->changePassword($hasher->hashPassword($user, $plainPassword));
            $entityManager->flush();
            $assistants->revokeAll($user);
            $session->remove(self::SESSION_TOKEN);
            $this->addFlash('ok', 'Votre mot de passe est changé. Connectez-vous avec le nouveau.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/password_reset.html.twig', ['form' => $form, 'email' => $user->getEmail()]);
    }
}
