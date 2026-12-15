<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Account\Plan\AccountPlans;
use App\Account\Plan\RemindExpiringAccess;
use App\Account\Plan\RemindExpiringAccessHandler;
use App\Admin\AdminAction;
use App\Entity\AccessGrant;
use App\Entity\User;
use App\Repository\AccessGrantRepository;
use App\Repository\AdminAuditEntryRepository;
use App\Repository\UserRepository;
use App\Tests\Support\LoggedInClientTrait;
use App\Twig\FormatExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Accès complet offert par un super-admin : octroi, échéance, retrait, e-mails, affichage.
 */
final class AccessGrantTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testGrantWithoutEndByDefaultAndTellTheColleague(): void
    {
        $client = self::createLoggedInClient(teacher: $admin, superAdmin: true);
        $colleague = self::createTeacher('Mme Colette');
        $id = $colleague->getId();

        $crawler = $client->request('GET', "/admin/inscrits/$id");
        self::assertSelectorTextContains('#offre-titre + p', 'Offre gratuite');
        $crawler = $client->click($crawler->selectLink('Offrir un accès complet')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('sans-fin', $crawler->filter('input[name="grant_access_form[duration]"]:checked')->attr('value'), 'Sans durée par défaut.');
        self::assertNotNull($crawler->filter('input[name="grant_access_form[notify]"]')->attr('checked'), 'Prévenir par e-mail est coché par défaut.');

        $client->submitForm('Offrir l\'accès complet', ['grant_access_form[reason]' => 'Collègue du département MMI']);
        self::assertResponseRedirects("/admin/inscrits/$id", 303);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', $colleague->getEmail());
        self::assertEmailTextBodyContains($email, 'sans limite de durée');

        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Mme Colette a un accès complet sans fin. Un e-mail l\'en informe.');
        self::assertSelectorTextContains('#offre-titre + p', 'Accès complet offert sans fin');

        $plan = static::getContainer()->get(AccountPlans::class)->for($colleague);
        self::assertTrue($plan->isFull());
        self::assertNull($plan->until);

        $entries = static::getContainer()->get(AdminAuditEntryRepository::class)->forTarget($colleague);
        self::assertSame(AdminAction::GrantAccess, $entries[0]->getAction());
        self::assertSame(['motif' => 'Collègue du département MMI', 'jusqu_au' => 'sans fin'], $entries[0]->getDetails());

        $crawler = $client->request('GET', '/admin/inscrits?filtre=acces-offert&q='.urlencode($colleague->getEmail()));
        self::assertStringContainsString('Accès complet', $crawler->filter('tbody')->text());

        // Ce que voit le collègue
        self::ensureKernelShutdown();
        $client = static::createClient();
        $client->loginUser($this->reload($colleague));
        $client->request('GET', '/compte');
        self::assertSelectorTextContains('.quota', 'Accès complet offert');
        self::assertSelectorTextContains('main', 'Pas de limite de sujets, sans limite de durée.');
    }

    public function testGrantUntilADateWithoutEmail(): void
    {
        $client = self::createLoggedInClient(superAdmin: true);
        $colleague = self::createTeacher();
        $id = $colleague->getId();

        $client->request('GET', "/admin/inscrits/$id/offrir");
        $client->submitForm('Offrir l\'accès complet', [
            'grant_access_form[reason]' => 'Essai',
            'grant_access_form[duration]' => 'date',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-error', 'Indiquez le dernier jour d\'accès.');

        $client->submitForm('Offrir l\'accès complet', [
            'grant_access_form[reason]' => 'Essai',
            'grant_access_form[duration]' => 'date',
            'grant_access_form[until]' => '2020-01-01',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-error', 'ne peut pas être passé');

        $until = AccessGrant::today()->modify('+30 days');
        $form = $client->getCrawler()->selectButton('Offrir l\'accès complet')->form([
            'grant_access_form[reason]' => 'Essai',
            'grant_access_form[duration]' => 'date',
            'grant_access_form[until]' => $until->format('Y-m-d'),
        ]);
        $notify = $form['grant_access_form[notify]'];
        self::assertInstanceOf(ChoiceFormField::class, $notify);
        $notify->untick();
        $client->submit($form);
        self::assertResponseRedirects("/admin/inscrits/$id", 303);
        self::assertEmailCount(0);

        $grant = static::getContainer()->get(AccessGrantRepository::class)->activeFor($colleague);
        self::assertNotNull($grant);
        self::assertSame($until->format('Y-m-d'), $grant->getExpiresOn()?->format('Y-m-d'));
        self::assertFalse($grant->isNotified());
    }

    public function testRevokeAndReplace(): void
    {
        $client = self::createLoggedInClient(superAdmin: true);
        $colleague = self::createTeacher();
        $id = $colleague->getId();

        $client->request('GET', "/admin/inscrits/$id/retirer-acces");
        self::assertResponseRedirects("/admin/inscrits/$id", 303);

        $client->request('GET', "/admin/inscrits/$id/offrir");
        $client->submitForm('Offrir l\'accès complet', ['grant_access_form[reason]' => 'Premier', 'grant_access_form[duration]' => '3-mois']);
        $crawler = $client->request('GET', "/admin/inscrits/$id/offrir");
        self::assertSelectorTextContains('.alert--info', 'Un accès est déjà en cours');
        $client->submitForm('Remplacer l\'accès', ['grant_access_form[reason]' => 'Second']);

        $grants = static::getContainer()->get(AccessGrantRepository::class);
        $history = $grants->historyFor($colleague);
        self::assertCount(2, $history);
        self::assertSame('Second', $grants->activeFor($colleague)?->getReason());
        self::assertSame('Remplacé par un nouvel accès', $history[1]->getRevokeReason());

        $client->request('GET', "/admin/inscrits/$id/retirer-acces");
        $client->submitForm('Retirer l\'accès complet', ['revoke_access_form[reason]' => '']);
        self::assertResponseStatusCodeSame(422);
        $client->submitForm('Retirer l\'accès complet', ['revoke_access_form[reason]' => 'Fin de la collaboration']);
        self::assertResponseRedirects("/admin/inscrits/$id", 303);

        self::assertNull($grants->activeFor($colleague));
        self::assertFalse(static::getContainer()->get(AccountPlans::class)->for($colleague)->isFull());
        self::assertSame(AdminAction::RevokeAccess, static::getContainer()->get(AdminAuditEntryRepository::class)->forTarget($colleague)[0]->getAction());
    }

    public function testGrantEndsAfterItsLastDay(): void
    {
        self::bootKernel();
        $grant = new AccessGrant(self::createTeacher(), 'admin@exemple.fr', 'Essai', new \DateTimeImmutable('2027-06-30'));

        self::assertTrue($grant->isActive(new \DateTimeImmutable('2027-06-30 21:59:00 UTC')), 'Encore le 30 juin à 23 h 59 à Paris.');
        self::assertFalse($grant->isActive(new \DateTimeImmutable('2027-06-30 22:00:00 UTC')), 'Fini le 1er juillet à 0 h à Paris.');
    }

    public function testReminderIsSentOnceTwoWeeksBefore(): void
    {
        self::bootKernel();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $today = AccessGrant::today();
        $soon = new AccessGrant(self::createTeacher(), 'admin', 'Bientôt', $today->modify('+10 days'));
        $later = new AccessGrant(self::createTeacher(), 'admin', 'Plus tard', $today->modify('+40 days'));
        $silent = new AccessGrant(self::createTeacher(), 'admin', 'Sans e-mail', $today->modify('+5 days'), false);
        $forever = new AccessGrant(self::createTeacher(), 'admin', 'Sans fin');
        foreach ([$soon, $later, $silent, $forever] as $grant) {
            $entityManager->persist($grant);
        }
        $entityManager->flush();

        $handler = static::getContainer()->get(RemindExpiringAccessHandler::class);
        self::assertSame(1, $handler(new RemindExpiringAccess()));
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', $soon->getUser()->getEmail());
        self::assertEmailHeaderSame($email, 'Subject', 'Tickly : votre accès complet prend fin le '.(new FormatExtension())->frDate($today->modify('+10 days')));

        self::assertSame(0, $handler(new RemindExpiringAccess()), 'Une seule fois.');
    }

    private function reload(User $user): User
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $fresh = static::getContainer()->get(UserRepository::class)->find($user->getId());
        self::assertInstanceOf(User::class, $fresh);

        return $fresh;
    }
}
