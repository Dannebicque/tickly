<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Admin\AdminAction;
use App\Demo\DemoLoader;
use App\Entity\AdminAuditEntry;
use App\Entity\User;
use App\Repository\AdminAuditEntryRepository;
use App\Repository\UserRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;

/**
 * Administration : accès réservé, liste des inscrits, suspension, journal, cloisonnement des épreuves.
 */
final class AdminTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string PASSWORD = 'une phrase de passe solide';

    public function testAdminIsClosedToVisitorsAndTeachers(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/inscrits');
        self::assertResponseRedirects('/connexion');

        self::ensureKernelShutdown();
        $client = self::createLoggedInClient();
        foreach (['/admin', '/admin/inscrits', '/admin/journal'] as $url) {
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        $crawler = $client->request('GET', '/compte');
        self::assertCount(0, $crawler->filter('a:contains("Administration")'), 'Le lien n\'apparaît que pour les super-admins.');
    }

    public function testRememberedSessionMustLogInAgainWithItsPassword(): void
    {
        $client = static::createClient();
        $admin = self::createTeacher();
        $admin->grantSuperAdmin();
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        // Session ouverte par « Rester connecté » : la même chose que loginUser(), avec un jeton remember-me
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set('_security_main', serialize(new RememberMeToken($admin, 'main')));
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $client->request('GET', '/epreuves');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/admin/inscrits');
        self::assertResponseRedirects('/connexion');
    }

    public function testListsAccountsWithCountsOnly(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $admin, superAdmin: true);
        $other = self::createTeacher('M. Zola');
        static::getContainer()->get(DemoLoader::class)->load($other);

        $crawler = $client->request('GET', '/admin/inscrits?q='.urlencode($other->getEmail()));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="status"]', '1 compte trouvé');
        $row = $crawler->filter('tbody tr');
        self::assertCount(1, $row);
        self::assertStringContainsString('M. Zola', $row->text());
        self::assertSame('4', trim($row->filter('td.num')->text()), 'Les épreuves sont comptées.');
        // Aucun titre d'épreuve, aucun élève
        self::assertStringNotContainsString('Dérivation', $client->getResponse()->getContent() ?: '');

        $crawler = $client->request('GET', '/admin/inscrits?tri=nom&ordre=asc');
        self::assertSelectorExists('th[aria-sort="ascending"] a:contains("Nom")');
        self::assertSelectorExists('footer a[href="/admin"]:contains("Administration")');
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');
        $client->request('GET', '/compte');
        self::assertSelectorExists('main a[href="/admin"]:contains("Ouvrir l\'administration")');

        $client->request('GET', '/admin/inscrits/'.$other->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'M. Zola');
        self::assertStringNotContainsString('Dérivation', $client->getResponse()->getContent() ?: '');
    }

    public function testSuperAdminCannotOpenSomeoneElsesExam(): void
    {
        $client = self::createLoggedInClient(superAdmin: true);
        $other = self::createTeacher();
        static::getContainer()->get(DemoLoader::class)->load($other);

        foreach (['/epreuves/derivation/questions', '/epreuves/derivation/notes'] as $url) {
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testSuspendAndReinstateAreAudited(): void
    {
        $client = self::createLoggedInClient(teacher: $admin, superAdmin: true);
        $other = self::createTeacher('M. Hugo');
        $id = $other->getId();

        $client->request('GET', "/admin/inscrits/$id/suspendre");
        self::assertResponseIsSuccessful();
        $client->submitForm('Suspendre le compte', ['suspend_account_form[reason]' => '   ']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('title', 'Erreur');
        self::assertSelectorTextContains('.field-error', 'Indiquez le motif de la suspension.');

        $client->submitForm('Suspendre le compte', ['suspend_account_form[reason]' => 'Inscription de test en masse']);
        self::assertResponseRedirects("/admin/inscrits/$id", 303);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Le compte de M. Hugo est suspendu');
        self::assertSelectorTextContains('.identity', 'Inscription de test en masse');

        $user = $this->reload($other);
        self::assertTrue($user->isSuspended());

        $client->submit($crawler->selectButton('Réactiver le compte')->form());
        self::assertResponseRedirects("/admin/inscrits/$id", 303);
        self::assertFalse($this->reload($other)->isSuspended());

        $entries = static::getContainer()->get(AdminAuditEntryRepository::class)->forTarget($this->reload($other));
        self::assertSame([AdminAction::Reinstate, AdminAction::Suspend], array_map(static fn (AdminAuditEntry $e): AdminAction => $e->getAction(), $entries));
        self::assertSame($admin->getEmail(), $entries[1]->getActorLabel());
        self::assertSame(['motif' => 'Inscription de test en masse'], $entries[1]->getDetails());

        $crawler = $client->request('GET', '/admin/journal?action=suspension');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($other->getEmail(), $crawler->filter('tbody')->text());
    }

    public function testCannotSuspendItselfOrAnotherSuperAdmin(): void
    {
        $client = self::createLoggedInClient(teacher: $admin, superAdmin: true);
        $otherAdmin = self::createTeacher();
        $otherAdmin->grantSuperAdmin();
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach ([$admin, $otherAdmin] as $target) {
            $client->request('POST', '/admin/inscrits/'.$target->getId().'/suspendre', ['suspend_account_form' => ['reason' => 'essai']]);
            self::assertResponseRedirects('/admin/inscrits/'.$target->getId(), 303);
            self::assertFalse($this->reload($target)->isSuspended());
        }
    }

    public function testReinstateNeedsAValidToken(): void
    {
        $client = self::createLoggedInClient(superAdmin: true);
        $other = self::createTeacher();
        $other->suspend('essai');
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('POST', '/admin/inscrits/'.$other->getId().'/reactiver', ['_token' => 'faux']);
        self::assertResponseRedirects();
        self::assertTrue($this->reload($other)->isSuspended());
    }

    public function testSuspendedAccountIsLoggedOutAndCannotLogIn(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $client->request('GET', '/epreuves');
        self::assertResponseIsSuccessful();

        $teacher = $this->reload($teacher);
        $teacher->suspend('essai');
        $teacher->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($teacher, self::PASSWORD));
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', '/epreuves');
        self::assertResponseRedirects('/connexion');
        $client->request('GET', '/epreuves');
        self::assertResponseRedirects('/connexion');

        // Mauvais mot de passe : la réponse ne révèle pas la suspension
        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['email' => $teacher->getEmail(), 'password' => 'mauvais mot de passe']);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Adresse e-mail ou mot de passe incorrect.');

        $client->submitForm('Se connecter', ['email' => $teacher->getEmail(), 'password' => self::PASSWORD]);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Ce compte est suspendu.');
        $client->request('GET', '/epreuves');
        self::assertResponseRedirects('/connexion');
    }

    public function testLoginRecordsTheDate(): void
    {
        $client = static::createClient();
        $teacher = self::createTeacher();
        $teacher->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($teacher, self::PASSWORD));
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertNull($teacher->getLastLoginAt());

        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['email' => $teacher->getEmail(), 'password' => self::PASSWORD]);
        self::assertResponseRedirects('/epreuves');

        self::assertNotNull($this->reload($teacher)->getLastLoginAt());
    }

    private function reload(User $user): User
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $fresh = static::getContainer()->get(UserRepository::class)->find($user->getId());
        self::assertInstanceOf(User::class, $fresh);

        return $fresh;
    }
}
