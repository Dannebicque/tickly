<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\EmailVerification;
use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Security\AccountSuspendedException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Connexion, inscription et déconnexion.
 */
final class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_exam_index');
        }

        $error = $authenticationUtils->getLastAuthenticationError();
        $message = match (true) {
            null === $error => null,
            $error instanceof TooManyLoginAttemptsAuthenticationException => 'Trop de tentatives de connexion. Patientez une minute, puis réessayez.',
            $error instanceof AccountSuspendedException => 'Ce compte est suspendu.',
            default => 'Adresse e-mail ou mot de passe incorrect.',
        };

        return $this->render('security/login.html.twig', [
            'last_email' => $authenticationUtils->getLastUsername(),
            'error' => $message,
            'hint' => $error instanceof AccountSuspendedException ? 'Pour en connaître la raison ou le faire réactiver, écrivez à l\'administrateur de Tickly.' : 'Vérifiez votre saisie, puis réessayez.',
        ], new Response(status: null === $message ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager,
        Security $security,
        EmailVerification $verification,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_exam_index');
        }

        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();
            $user->setPassword($hasher->hashPassword($user, $plainPassword));
            $entityManager->persist($user);
            $entityManager->flush();

            $security->login($user, 'form_login', 'main');
            $this->addFlash('ok', 'Votre compte est créé. Bienvenue sur Tickly !');
            if ($verification->send($user)) {
                $this->addFlash('info', \sprintf('Un lien pour confirmer votre adresse est parti vers %s.', $user->getEmail()));
            }

            return $this->redirectToRoute('app_exam_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
        ]);
    }

    /** Interceptée par le pare-feu (config/packages/security.yaml). */
    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Cette route est gérée par le pare-feu.');
    }
}
