<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\NewPasswordFormType;
use App\Form\ProfileFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Compte de l'enseignant : nom affiché et mot de passe.
 */
final class AccountController extends AbstractController
{
    #[Route('/compte', name: 'app_account', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
        Security $security,
    ): Response {
        $profile = $this->container->get('form.factory')->createNamed('profile', ProfileFormType::class, $user);
        $profile->handleRequest($request);
        if ($profile->isSubmitted() && $profile->isValid()) {
            $entityManager->flush();
            $this->addFlash('ok', 'Votre nom est enregistré.');

            return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        }
        if ($profile->isSubmitted()) {
            // Nom refusé : on ne garde pas la valeur invalide dans l'en-tête de la page
            $entityManager->refresh($user);
        }

        $password = $this->container->get('form.factory')->createNamed('password', NewPasswordFormType::class, null, ['ask_current' => true]);
        $password->handleRequest($request);
        if ($password->isSubmitted() && $password->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $password->get('plainPassword')->getData();
            $user->changePassword($hasher->hashPassword($user, $plainPassword));
            $entityManager->flush();
            // La session change d'empreinte : on la renouvelle pour rester connecté sur cet appareil
            $security->login($user, 'form_login', 'main');
            $this->addFlash('ok', 'Votre mot de passe est changé. Les autres appareils devront se reconnecter.');

            return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        }

        $invalid = ($profile->isSubmitted() && !$profile->isValid()) || ($password->isSubmitted() && !$password->isValid());

        return $this->render('account/index.html.twig', [
            'profile' => $profile,
            'password' => $password,
            'invalid' => $invalid,
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
