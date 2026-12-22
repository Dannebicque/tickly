<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Account\AccountExportDelivery;
use App\Admin\AdminAction;
use App\Entity\AdminAuditEntry;
use App\Repository\AdminAuditEntryRepository;
use App\Repository\UserRepository;
use App\Tests\Support\LoggedInClientTrait;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

/**
 * Données d'un compte (RGPD) : téléchargement par la personne, envoi par l'administration,
 * suppression à la demande avec trace au journal.
 */
final class AccountExportTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testTeacherDownloadsAllTheirData(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $crawler = $client->request('GET', '/compte');
        $client->submit($crawler->selectButton('Télécharger mes données')->form());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        self::assertStringContainsString('tickly-mes-donnees-', (string) $client->getResponse()->headers->get('Content-Disposition'));
        $files = $this->unzip($client->getInternalResponse()->getContent());

        $account = json_decode($files['compte.json'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($account);
        self::assertSame($teacher->getEmail(), $account['compte']['adresse']);
        self::assertCount(4, $account['epreuves']);
        self::assertArrayHasKey('epreuves/derivation/sujet.txt', $files);
        self::assertStringContainsString('## ', $files['epreuves/derivation/sujet.txt'], 'Le sujet est au format texte Tickly.');
        self::assertNotEmpty(array_filter(array_keys($files), static fn (string $name): bool => str_starts_with($name, 'eleves/') && str_ends_with($name, '.csv')));
        self::assertNotEmpty(array_filter(array_keys($files), static fn (string $name): bool => str_ends_with($name, '/notes.csv')), 'Les notes des épreuves avec une liste d\'élèves.');
        self::assertEmpty(array_filter(array_keys($files), static fn (string $name): bool => str_ends_with($name, '.pdf') || str_contains($name, 'scan')), 'Ni scans ni PDF.');
        self::assertArrayHasKey('LISEZMOI.txt', $files);

        $client->request('POST', '/compte/donnees', ['_token' => 'faux']);
        self::assertResponseRedirects('/compte', 303);
    }

    public function testAdminSendsTheDataToThePersonWithoutSeeingIt(): void
    {
        $client = self::createLoggedInClient(teacher: $admin, superAdmin: true);
        $teacher = self::createTeacher('Mme Germain');
        $id = $teacher->getId();

        $crawler = $client->request('GET', "/admin/inscrits/$id");
        $client->submit($crawler->selectButton('Envoyer ses données à '.$teacher->getEmail())->form());
        self::assertResponseRedirects("/admin/inscrits/$id", 303);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $teacher->getEmail());
        self::assertEmailTextBodyContains($email, 'Valable jusqu\'au');
        $link = $this->link($email);

        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Les données sont envoyées à '.$teacher->getEmail());
        self::assertStringNotContainsString(parse_url($link, \PHP_URL_PATH) ?: 'x', $client->getResponse()->getContent() ?: '', 'L\'administrateur ne voit pas le lien.');
        $entries = static::getContainer()->get(AdminAuditEntryRepository::class)->forTarget($teacher);
        self::assertSame(AdminAction::SendExport, $entries[0]->getAction());

        // Le lien, sans connexion
        $client->getCookieJar()->clear();
        $client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        self::assertArrayHasKey('compte.json', $this->unzip($client->getInternalResponse()->getContent()));

        // Signature modifiée ou lien inconnu : page claire, pas d'archive
        $client->request('GET', preg_replace('/_hash=[^&]+/', '_hash=faux', $link) ?? $link);
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('h1', 'Ce lien ne fonctionne plus');
        $client->request('GET', '/donnees/'.str_repeat('0', 32));
        self::assertResponseStatusCodeSame(410);
    }

    public function testExportsAreErasedAfterSevenDays(): void
    {
        self::bootKernel();
        $delivery = static::getContainer()->get(AccountExportDelivery::class);
        $teacher = self::createTeacher();
        self::assertTrue($delivery->send($teacher));
        $token = $this->token($this->link(self::getMailerMessage()));
        self::assertNotNull($delivery->path($token));

        self::assertSame(0, $delivery->purge(new \DateTimeImmutable('+6 days')));
        self::assertNotNull($delivery->path($token));
        self::assertGreaterThanOrEqual(1, $delivery->purge(new \DateTimeImmutable(\sprintf('+%d days +1 hour', AccountExportDelivery::LIFETIME_DAYS))));
        self::assertNull($delivery->path($token));
        self::assertNull($delivery->path('../../.env'));
    }

    public function testAdminDeletesAnAccountOnRequest(): void
    {
        $client = self::createLoggedInClient(teacher: $admin, superAdmin: true);
        $teacher = self::createTeacher('M. Perec');
        static::getContainer()->get(\App\Demo\DemoLoader::class)->load($teacher);
        static::getContainer()->get(UsageRecorder::class)->record($teacher, UsageKind::PagesRead, 7);
        $id = $teacher->getId();
        $email = $teacher->getEmail();

        $crawler = $client->request('GET', "/admin/inscrits/$id");
        $crawler = $client->click($crawler->selectLink('Supprimer le compte…')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Supprimer le compte de M. Perec ?');
        self::assertSelectorTextContains('.lead + ul', '4 épreuves');
        self::assertNotNull($crawler->filter('input[name="admin_delete_account_form[sendExport]"]')->attr('checked'), 'L\'envoi des données est proposé par défaut.');

        $client->submitForm('Supprimer définitivement ce compte', [
            'admin_delete_account_form[reason]' => '',
            'admin_delete_account_form[confirmEmail]' => 'autre@exemple.fr',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-error', 'Indiquez le motif de la suppression.');
        self::assertAnySelectorTextContains('.field-error', 'L\'adresse ne correspond pas à celle du compte.');
        self::assertEmailCount(0);

        $client->submitForm('Supprimer définitivement ce compte', [
            'admin_delete_account_form[reason]' => 'Demande par e-mail du 15 décembre',
            'admin_delete_account_form[confirmEmail]' => strtoupper($email),
        ]);
        self::assertResponseRedirects('/admin/inscrits', 303);
        self::assertEmailCount(1);
        $link = $this->link(self::getMailerMessage());

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertNull(static::getContainer()->get(UserRepository::class)->find($id), 'Le compte est supprimé.');
        $connection = static::getContainer()->get(Connection::class);
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM exam WHERE owner_id = :id', ['id' => $id]));
        self::assertSame(7, (int) $connection->fetchOne("SELECT SUM(quantity) FROM usage_event WHERE user_id IS NULL AND kind = 'pages-lues' AND quantity = 7"), 'Les totaux d\'usage restent, sans le compte.');

        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Le compte de M. Perec ('.$email.') et toutes ses données sont supprimés. Ses données lui ont été envoyées.');

        $entry = static::getContainer()->get(AdminAuditEntryRepository::class)->findOneBy(['action' => AdminAction::DeleteAccount, 'targetEmail' => $email]);
        self::assertInstanceOf(AdminAuditEntry::class, $entry);
        self::assertNull($entry->getTarget());
        self::assertSame('Demande par e-mail du 15 décembre', $entry->getDetails()['motif'] ?? null);
        self::assertSame($admin->getId(), $entry->getActor()?->getId());
        $client->request('GET', '/admin/journal');
        self::assertAnySelectorTextContains('tbody tr', $email);

        // Le lien reçu juste avant reste valable : c'est le but
        $client->getCookieJar()->clear();
        $client->request('GET', $link);
        self::assertResponseIsSuccessful();
    }

    public function testCannotDeleteItselfOrASuperAdmin(): void
    {
        $client = self::createLoggedInClient(teacher: $admin, superAdmin: true);
        $other = self::createTeacher();
        $other->grantSuperAdmin();
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach ([$admin, $other] as $account) {
            $client->request('GET', '/admin/inscrits/'.$account->getId().'/supprimer');
            self::assertResponseRedirects('/admin/inscrits/'.$account->getId(), 303);
            $crawler = $client->followRedirect();
            self::assertSelectorExists('[role="status"]');
            self::assertCount(0, $crawler->selectLink('Supprimer le compte…'));
        }
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->find($other->getId()));
    }

    public function testTeachersCannotUseTheseAdminActions(): void
    {
        $client = self::createLoggedInClient();
        $other = self::createTeacher();
        foreach (['GET /admin/inscrits/%d/supprimer', 'POST /admin/inscrits/%d/supprimer', 'POST /admin/inscrits/%d/donnees'] as $route) {
            [$method, $url] = explode(' ', \sprintf($route, $other->getId()));
            $client->request($method, $url);
            self::assertResponseStatusCodeSame(403, $route);
        }
        self::assertEmailCount(0);
    }

    /** @return array<string, string> nom => contenu */
    private function unzip(string $content): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tickly-test-');
        file_put_contents($path, $content);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            $files[$name] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);

        return $files;
    }

    private function link(?\Symfony\Component\Mime\RawMessage $email): string
    {
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#https?://\S+/donnees/[a-f0-9]{32}\S*#', (string) $email->getTextBody(), $match));

        return $match[0];
    }

    private function token(string $link): string
    {
        self::assertSame(1, preg_match('#/donnees/([a-f0-9]{32})#', $link, $match));

        return $match[1];
    }
}
