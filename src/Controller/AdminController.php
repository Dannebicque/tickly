<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\AdminAction;
use App\Admin\AdminAudit;
use App\Admin\UserDirectory;
use App\Admin\UserFilter;
use App\Admin\UserSort;
use App\Entity\User;
use App\Form\SuspendAccountFormType;
use App\Repository\AdminAuditEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Administration de l'instance : inscrits, suspension, journal d'audit.
 *
 * Ne lit jamais le contenu des épreuves ni les données des élèves : les seuls chiffres
 * viennent de UserDirectory (voir AdminIsolationTest). Une session ouverte par
 * « Rester connecté » ne suffit pas : il faut s'être connecté avec son mot de passe.
 */
#[Route('/admin')]
#[IsGranted(User::ROLE_SUPER_ADMIN)]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class AdminController extends AbstractController
{
    private const int AUDIT_PER_PAGE = 50;

    #[Route('', name: 'app_admin', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/inscrits', name: 'app_admin_users', methods: ['GET'])]
    public function users(Request $request, UserDirectory $directory): Response
    {
        $query = mb_substr(trim($request->query->getString('q')), 0, 100);
        $filter = UserFilter::tryFrom($request->query->getString('filtre')) ?? UserFilter::All;
        $sort = UserSort::tryFrom($request->query->getString('tri')) ?? UserSort::CreatedAt;
        $descending = match ($request->query->getString('ordre')) {
            'asc' => false,
            'desc' => true,
            default => $sort->defaultDescending(),
        };
        $page = max(1, $request->query->getInt('page', 1));

        $result = $directory->search($query, $filter, $sort, $descending, $page);
        $pages = max(1, (int) ceil($result['total'] / UserDirectory::PER_PAGE));

        return $this->render('admin/users.html.twig', [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'query' => $query,
            'filter' => $filter,
            'sort' => $sort,
            'descending' => $descending,
            'page' => min($page, $pages),
            'pages' => $pages,
        ]);
    }

    #[Route('/inscrits/{id}', name: 'app_admin_user', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function user(User $account, UserDirectory $directory, AdminAuditEntryRepository $audit): Response
    {
        return $this->render('admin/user.html.twig', [
            'account' => $account,
            'exams' => $directory->examCount($account),
            'history' => $audit->forTarget($account),
        ]);
    }

    #[Route('/inscrits/{id}/suspendre', name: 'app_admin_user_suspend', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function suspend(
        User $account,
        Request $request,
        #[CurrentUser] User $admin,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($refusal = $this->suspensionRefusal($account, $admin)) {
            $this->addFlash('error', $refusal);

            return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(SuspendAccountFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $reason */
            $reason = $form->get('reason')->getData();
            $account->suspend($reason);
            $audit->record($admin, AdminAction::Suspend, $account, ['motif' => trim($reason)]);
            $entityManager->flush();
            $this->addFlash('ok', \sprintf('Le compte de %s est suspendu. Il ne peut plus se connecter ; ses données sont conservées.', $account->getDisplayName()));

            return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        $invalid = $form->isSubmitted();

        return $this->render('admin/suspend.html.twig', [
            'account' => $account,
            'form' => $form,
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/inscrits/{id}/reactiver', name: 'app_admin_user_reinstate', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function reinstate(
        User $account,
        Request $request,
        #[CurrentUser] User $admin,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('reinstate-'.$account->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Envoyez-le à nouveau.');
        } elseif ($account->isSuspended()) {
            $account->reinstate();
            $audit->record($admin, AdminAction::Reinstate, $account);
            $entityManager->flush();
            $this->addFlash('ok', \sprintf('Le compte de %s est réactivé.', $account->getDisplayName()));
        }

        return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/journal', name: 'app_admin_audit', methods: ['GET'])]
    public function audit(Request $request, AdminAuditEntryRepository $entries): Response
    {
        $action = AdminAction::tryFrom($request->query->getString('action'));
        $page = max(1, $request->query->getInt('page', 1));
        $result = $entries->page($action, $page, self::AUDIT_PER_PAGE);
        $total = \count($result);

        return $this->render('admin/audit.html.twig', [
            'entries' => $result,
            'total' => $total,
            'action' => $action,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::AUDIT_PER_PAGE)),
        ]);
    }

    /** Raison de refuser la suspension, ou null si elle est permise. */
    private function suspensionRefusal(User $account, User $admin): ?string
    {
        return match (true) {
            $account->getId() === $admin->getId() => 'Vous ne pouvez pas suspendre votre propre compte.',
            $account->isSuperAdmin() => 'Un super-admin ne se suspend pas d\'ici : retirez-lui d\'abord le rôle en console (app:admin:retirer).',
            $account->isSuspended() => 'Ce compte est déjà suspendu.',
            default => null,
        };
    }
}
