<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\AccountDeletion;
use App\Account\AccountExportDelivery;
use App\Account\Plan\AccessGrantMailer;
use App\Account\RegistrationLimit;
use App\Admin\AdminAction;
use App\Admin\AdminAudit;
use App\Admin\ServiceHealth;
use App\Admin\UsageStats;
use App\Admin\UserDirectory;
use App\Admin\UserFilter;
use App\Admin\UserSort;
use App\Entity\AccessGrant;
use App\Entity\User;
use App\Form\AdminDeleteAccountFormType;
use App\Form\GrantAccessFormType;
use App\Form\RevokeAccessFormType;
use App\Form\SuspendAccountFormType;
use App\Repository\AccessGrantRepository;
use App\Repository\AdminAuditEntryRepository;
use App\Twig\FormatExtension;
use App\Usage\UsageKind;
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
    public function dashboard(UsageStats $stats): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'totals' => $stats->totals(),
            'months' => $stats->monthly(),
            'kinds' => UsageKind::cases(),
        ]);
    }

    #[Route('/inscrits', name: 'app_admin_users', methods: ['GET'])]
    public function users(Request $request, UserDirectory $directory, AccessGrantRepository $grants): Response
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
            'grants' => $grants->activeForUsers(array_map(static fn ($row): User => $row->user, $result['rows'])),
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
    public function user(User $account, UserDirectory $directory, AdminAuditEntryRepository $audit, AccessGrantRepository $grants, UsageStats $stats): Response
    {
        return $this->render('admin/user.html.twig', [
            'exportDays' => AccountExportDelivery::LIFETIME_DAYS,
            'account' => $account,
            'exams' => $directory->examCount($account),
            'usage' => $stats->forUser($account),
            'kinds' => UsageKind::cases(),
            'history' => $audit->forTarget($account),
            'grant' => $grants->activeFor($account),
            'grants' => $grants->historyFor($account),
        ]);
    }

    #[Route('/inscrits/{id}/offrir', name: 'app_admin_user_grant', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function grant(
        User $account,
        Request $request,
        #[CurrentUser] User $admin,
        AccessGrantRepository $grants,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
        AccessGrantMailer $mailer,
    ): Response {
        $current = $grants->activeFor($account);
        $form = $this->createForm(GrantAccessFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{reason: string, duration: string, until: ?\DateTimeImmutable, notify: bool} $data */
            $data = $form->getData();
            $expiresOn = GrantAccessFormType::expiresOn($data['duration'], $data['until']);
            // Un seul accès en cours : le nouveau remplace l'ancien
            $current?->revoke($admin->getEmail(), 'Remplacé par un nouvel accès');
            $grant = new AccessGrant($account, $admin->getEmail(), $data['reason'], $expiresOn, $data['notify']);
            $entityManager->persist($grant);
            $audit->record($admin, AdminAction::GrantAccess, $account, [
                'motif' => $grant->getReason(),
                'jusqu_au' => $expiresOn?->format('Y-m-d') ?? 'sans fin',
            ]);
            $entityManager->flush();
            $notified = $data['notify'] && !$account->isSuspended() && $mailer->sendGranted($grant);
            $this->addFlash('ok', \sprintf('%s a un accès complet %s.%s', $account->getDisplayName(), null === $expiresOn ? 'sans fin' : 'jusqu\'au '.$this->frDay($expiresOn).' inclus', $notified ? ' Un e-mail l\'en informe.' : ''));
            if ($data['notify'] && !$notified) {
                $this->addFlash('warn', $account->isSuspended()
                    ? 'Aucun e-mail envoyé : le compte est suspendu.'
                    : 'L\'e-mail n\'a pas pu partir. L\'accès est bien accordé : prévenez la personne autrement.');
            }

            return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/grant.html.twig', [
            'account' => $account,
            'current' => $current,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/inscrits/{id}/retirer-acces', name: 'app_admin_user_revoke', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function revoke(
        User $account,
        Request $request,
        #[CurrentUser] User $admin,
        AccessGrantRepository $grants,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
    ): Response {
        $current = $grants->activeFor($account);
        if (null === $current) {
            $this->addFlash('error', 'Ce compte n\'a pas d\'accès complet offert en cours.');

            return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(RevokeAccessFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $reason */
            $reason = $form->get('reason')->getData();
            $current->revoke($admin->getEmail(), $reason);
            $audit->record($admin, AdminAction::RevokeAccess, $account, ['motif' => trim($reason)]);
            $entityManager->flush();
            $this->addFlash('ok', \sprintf('L\'accès complet de %s est retiré : le compte revient à l\'offre gratuite.', $account->getDisplayName()));

            return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/revoke.html.twig', [
            'account' => $account,
            'current' => $current,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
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

    private function frDay(\DateTimeImmutable $day): string
    {
        return (new FormatExtension())->frDate($day);
    }

    #[Route('/sante', name: 'app_admin_health', methods: ['GET'])]
    public function health(ServiceHealth $health, RegistrationLimit $registrations): Response
    {
        return $this->render('admin/health.html.twig', [
            'queue' => $health->queue(),
            'failed' => $health->failedTasks(),
            'storage' => $health->storage(),
            'registrations' => $registrations,
            'staleMinutes' => ServiceHealth::STALE_MINUTES,
        ]);
    }

    #[Route('/sante/espace', name: 'app_admin_health_storage', methods: ['POST'])]
    public function refreshStorage(Request $request, ServiceHealth $health): Response
    {
        if ($this->isCsrfTokenValid('admin-storage', $request->getPayload()->getString('_token'))) {
            $health->storage(refresh: true);
            $this->addFlash('ok', 'La place occupée est mesurée à nouveau.');
        }

        return $this->redirectToRoute('app_admin_health', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/sante/taches/{id}/{action}', name: 'app_admin_health_task', requirements: ['id' => Requirement::DIGITS, 'action' => 'relancer|abandonner'], methods: ['POST'])]
    public function task(
        string $id,
        string $action,
        Request $request,
        #[CurrentUser] User $admin,
        ServiceHealth $health,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('admin-task-'.$id, $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Envoyez-le à nouveau.');

            return $this->redirectToRoute('app_admin_health', [], Response::HTTP_SEE_OTHER);
        }
        $retry = 'relancer' === $action;
        $task = $retry ? $health->retry($id) : $health->discard($id);
        if (null === $task) {
            $this->addFlash('warn', 'Cette tâche n\'est plus en échec : elle a déjà été relancée ou abandonnée.');
        } else {
            $audit->record($admin, $retry ? AdminAction::RetryTask : AdminAction::DiscardTask, null, ['tache' => $task->label, 'erreur' => $task->error]);
            $entityManager->flush();
            $this->addFlash('ok', $retry ? \sprintf('Tâche relancée : %s.', $task->label) : \sprintf('Tâche abandonnée : %s.', $task->label));
        }

        return $this->redirectToRoute('app_admin_health', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/inscrits/{id}/donnees', name: 'app_admin_user_export', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function sendExport(
        User $account,
        Request $request,
        #[CurrentUser] User $admin,
        AccountExportDelivery $delivery,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('admin-export-'.$account->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Envoyez-le à nouveau.');
        } elseif ($delivery->send($account)) {
            $audit->record($admin, AdminAction::SendExport, $account);
            $entityManager->flush();
            $this->addFlash('ok', \sprintf('Les données sont envoyées à %s : un lien valable %d jours.', $account->getEmail(), AccountExportDelivery::LIFETIME_DAYS));
        } else {
            $this->addFlash('error', 'L\'e-mail n\'est pas parti : rien n\'a été envoyé. Vérifiez l\'envoi des e-mails, puis réessayez.');
        }

        return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/inscrits/{id}/supprimer', name: 'app_admin_user_delete', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function delete(
        User $account,
        Request $request,
        #[CurrentUser] User $admin,
        UserDirectory $directory,
        AccountExportDelivery $delivery,
        AccountDeletion $deletion,
        AdminAudit $audit,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($refusal = $this->deletionRefusal($account, $admin)) {
            $this->addFlash('error', $refusal);

            return $this->redirectToRoute('app_admin_user', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(AdminDeleteAccountFormType::class, null, ['account_email' => $account->getEmail()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $reason */
            $reason = $form->get('reason')->getData();
            $sendExport = true === $form->get('sendExport')->getData();
            if ($sendExport && !$delivery->send($account)) {
                // Rien n'est supprimé tant que la personne n'a pas reçu ce qui lui était promis
                $this->addFlash('error', 'L\'e-mail avec ses données n\'est pas parti : le compte n\'est pas supprimé. Vérifiez l\'envoi des e-mails, ou décochez l\'envoi des données.');

                return $this->redirectToRoute('app_admin_user_delete', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
            }
            $name = $account->getDisplayName();
            $email = $account->getEmail();
            $audit->record($admin, AdminAction::DeleteAccount, $account, ['motif' => trim($reason), 'donnees' => $sendExport ? 'envoyées' : 'non envoyées']);
            $entityManager->flush();
            // Le journal garde l'adresse ; son lien vers le compte passe à vide (ON DELETE SET NULL)
            $deletion->delete($account);
            $this->addFlash('ok', \sprintf('Le compte de %s (%s) et toutes ses données sont supprimés.%s', $name, $email, $sendExport ? ' Ses données lui ont été envoyées.' : ''));

            return $this->redirectToRoute('app_admin_users', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/delete.html.twig', [
            'account' => $account,
            'examCount' => $directory->examCount($account),
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Raison de refuser la suppression, ou null si elle est permise. */
    private function deletionRefusal(User $account, User $admin): ?string
    {
        return match (true) {
            $account->getId() === $admin->getId() => 'Votre propre compte se supprime depuis la page Compte.',
            $account->isSuperAdmin() => 'Un super-admin ne se supprime pas d\'ici : retirez-lui d\'abord le rôle en console (app:admin:retirer).',
            default => null,
        };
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
