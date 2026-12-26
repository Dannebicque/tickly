<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\AccountDeletion;
use App\Account\AccountExport;
use App\Assistant\AssistantAuthorization;
use App\Entity\User;
use App\Form\DeleteAccountFormType;
use App\Form\NewPasswordFormType;
use App\Form\ProfileFormType;
use App\Repository\ExamRepository;
use App\Repository\StudentListRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Compte de l'enseignant : nom affiché, mot de passe, ses données et la suppression du compte.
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
        AssistantAuthorization $assistants,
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
            $assistants->revokeAll($user);
            // La session change d'empreinte : on la renouvelle pour rester connecté sur cet appareil
            $security->login($user, 'form_login', 'main');
            $this->addFlash('ok', 'Votre mot de passe est changé. Les autres appareils et les assistants IA devront se reconnecter.');

            return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        }

        $invalid = ($profile->isSubmitted() && !$profile->isValid()) || ($password->isSubmitted() && !$password->isValid());

        return $this->render('account/index.html.twig', [
            'profile' => $profile,
            'password' => $password,
            'invalid' => $invalid,
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Toutes ses données dans une archive ZIP, téléchargée tout de suite (rien n'est gardé sur le serveur). */
    #[Route('/compte/donnees', name: 'app_account_export', methods: ['POST'])]
    public function export(Request $request, #[CurrentUser] User $user, AccountExport $export): Response
    {
        if (!$this->isCsrfTokenValid('account-export', $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Envoyez-le à nouveau.');

            return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        }
        $path = tempnam(sys_get_temp_dir(), 'tickly-export-');
        \assert(false !== $path);
        $export->write($user, $path);

        $response = new BinaryFileResponse($path, headers: ['Content-Type' => 'application/zip'], public: false);
        $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, AccountExport::fileName());

        return $response->deleteFileAfterSend();
    }

    #[Route('/compte/supprimer', name: 'app_account_delete', methods: ['GET', 'POST'])]
    public function delete(
        Request $request,
        #[CurrentUser] User $user,
        AccountDeletion $deletion,
        Security $security,
        ExamRepository $exams,
        StudentListRepository $lists,
    ): Response {
        $form = $this->createForm(DeleteAccountFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $email = $user->getEmail();
            $deletion->delete($user);
            // Déconnexion sans jeton : le compte n'existe plus
            $security->logout(false);
            $this->addFlash('ok', \sprintf('Le compte %s et toutes ses données sont supprimés.', $email));

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/delete.html.twig', [
            'form' => $form,
            'examCount' => $exams->count(['owner' => $user]),
            'listCount' => $lists->count(['owner' => $user]),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
