<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Entity\User;
use App\Print\CopyGenerator;
use App\Repository\ExamRepository;
use App\Repository\UserRepository;
use App\Storage\AccountStorage;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Garde-fous d'une instance publique : nombre d'inscriptions et place par compte. */
final class LimitsTest extends WebTestCase
{
    use LoggedInClientTrait;

    /** @var array<string, string> */
    private array $changed = [];

    protected function tearDown(): void
    {
        foreach ($this->changed as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        $this->changed = [];
        parent::tearDown();
    }

    public function testRegistrationsFromOneConnectionAreLimited(): void
    {
        $this->setting('TICKLY_REGISTRATIONS_PER_HOUR', '2');
        $client = static::createClient();
        $network = \sprintf('2001:db8:%x:%x', random_int(1, 0xFFFF), random_int(1, 0xFFFF));

        // Une erreur de saisie ne compte pas
        $this->register($client, $network.'::1', email: 'pas-une-adresse');
        self::assertResponseStatusCodeSame(422);

        // Deux adresses IPv6 du même abonné comptent ensemble
        $this->register($client, $network.'::1');
        self::assertResponseRedirects('/epreuves', 303);
        $this->register($client, $network.':1:2:3:4');
        self::assertResponseRedirects('/epreuves', 303);

        $email = $this->register($client, $network.'::5');
        self::assertResponseStatusCodeSame(429);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorTextContains('[role="alert"]', 'Trop de comptes viennent d\'être créés depuis votre connexion internet');
        self::assertInputValueSame('registration_form[email]', $email);
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]));

        // Une autre connexion n'est pas touchée
        $this->register($client, \sprintf('2001:db9:%x::1', random_int(1, 0xFFFF)));
        self::assertResponseRedirects('/epreuves', 303);
    }

    public function testRegistrationsOfTheDayAreLimited(): void
    {
        $this->setting('TICKLY_REGISTRATIONS_PER_DAY', '1');
        $client = static::createClient();
        // Formulaire ouvert avant que la limite ne soit atteinte
        static::getContainer()->get(EntityManagerInterface::class)->createQuery('UPDATE '.User::class.' u SET u.createdAt = :old')->setParameter('old', new \DateTimeImmutable('-2 days'))->execute();
        $client->request('GET', '/inscription');
        $admin = self::createTeacher();
        $admin->grantSuperAdmin();
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->submitForm('Créer mon compte', self::fields('refus-'.bin2hex(random_bytes(4)).'@exemple.fr'));
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role="alert"]', 'les inscriptions sont en pause');

        // Ensuite, c'est dit avant de remplir le formulaire
        $client->request('GET', '/inscription');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert:not([class*="--"])', 'Les inscriptions sont en pause');
        self::assertSelectorNotExists('#registration_form_email');

        $client->loginUser($admin);
        $client->request('GET', '/admin/sante');
        self::assertSelectorTextContains('#inscriptions-titre + p', '1 compte créé ces dernières 24 heures, pour une limite de 1.');
        self::assertSelectorTextContains('.alert:not([class*="--"])', 'Les inscriptions sont en pause');
    }

    public function testDepositIsRefusedWhenItDoesNotFit(): void
    {
        $this->setting('TICKLY_STORAGE_PER_ACCOUNT_MB', '1');
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->fill($teacher, 900 * 1024);

        $client->request('GET', '/compte');
        self::assertSelectorTextContains('.panel', '900 Ko sur 1 Mo (87 %)');
        self::assertSelectorTextContains('.alert:not([class*="--"])', 'Votre espace est bientôt plein');

        $this->deposit($client, 200 * 1024);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#scan_upload_form_files_error1', 'Pas assez de place : il vous reste 124 Ko sur 1 Mo, et il en faut 200 Ko.');
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(ScanDeposit::class)->count(['owner' => $teacher->getId()]));

        $this->deposit($client, 10 * 1024);
        self::assertResponseRedirects('/depots', 303);
    }

    public function testFullAccountCannotScanGenerateOrAddImages(): void
    {
        $this->setting('TICKLY_STORAGE_PER_ACCOUNT_MB', '1');
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'thermo');
        self::assertInstanceOf(Exam::class, $exam);
        $crawler = $client->request('GET', '/epreuves/thermo/questions');
        /** @var array{csrfToken: string} $props */
        $props = json_decode((string) $crawler->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value'), true, flags: \JSON_THROW_ON_ERROR);
        // Les scans des épreuves et les copies générées comptent aussi
        $filesystem = new Filesystem();
        $filesystem->remove(\sprintf('%s/%d.pdf', static::getContainer()->getParameter('app.copies_dir'), $exam->getId()));
        $filesystem->dumpFile(\sprintf('%s/%d/pages/1/p.png', static::getContainer()->getParameter('app.scans_dir'), $exam->getId()), str_repeat('x', 600 * 1024));
        $filesystem->dumpFile(\sprintf('%s/%d.corrige.pdf', static::getContainer()->getParameter('app.copies_dir'), $exam->getId()), str_repeat('x', 500 * 1024));

        $png = (string) tempnam(sys_get_temp_dir(), 'tickly-image-');
        file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $client->request('POST', '/epreuves/thermo/images', files: ['image' => new UploadedFile($png, 'a.png', null, null, true)], server: ['HTTP_X_CSRF_TOKEN' => $props['csrfToken']]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Votre espace est plein (1 Mo)', (string) json_decode((string) $client->getResponse()->getContent(), true)['error']);

        $this->deposit($client, 1024);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.alert:not([class*="--"])', 'Vous ne pouvez plus déposer de scans ni générer de copies.');
        self::assertSelectorTextContains('#scan_upload_form_files_error1', 'Votre espace est plein');

        if (static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            $client->request('GET', '/epreuves/derivation/impression');
            $client->submitForm('Générer les copies', ['generate_copies_form[understood]' => '1']);
            self::assertResponseRedirects('/epreuves/derivation/impression', 303);
            $client->followRedirect();
            self::assertSelectorTextContains('[role="status"]', 'Votre espace est plein');
        }

        // Sans plafond, rien n'est refusé
        self::ensureKernelShutdown();
        $this->setting('TICKLY_STORAGE_PER_ACCOUNT_MB', '0');
        static::createClient();
        self::assertNull(static::getContainer()->get(AccountStorage::class)->refuse($teacher, 10 ** 12));
    }

    private function setting(string $name, string $value): void
    {
        $this->changed[$name] ??= (string) $_ENV[$name];
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    /** Un fichier dans les dépôts de l'enseignant, sans passer par l'envoi. */
    private function fill(User $teacher, int $bytes): void
    {
        $directory = \sprintf('%s/depots/%d', static::getContainer()->getParameter('app.scans_dir'), $teacher->getId());
        // La base est neuve à chaque lancement, pas les dossiers : le même numéro de compte a pu servir
        (new Filesystem())->remove($directory);
        (new Filesystem())->dumpFile($directory.'/plein.pdf', str_repeat('x', $bytes));
    }

    private function deposit(KernelBrowser $client, int $bytes): void
    {
        $token = $client->request('GET', '/depots')->filter('input[name="scan_upload_form[_token]"]')->attr('value');
        $path = (string) tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, str_pad("%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n", $bytes));
        $client->request('POST', '/depots', ['scan_upload_form' => ['_token' => $token]], ['scan_upload_form' => ['files' => [new UploadedFile($path, 'paquet.pdf', 'application/pdf', null, true)]]]);
    }

    private function register(KernelBrowser $client, string $ip, ?string $email = null): string
    {
        $client->getCookieJar()->clear();
        $email ??= 'limite-'.bin2hex(random_bytes(6)).'@exemple.fr';
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', self::fields($email));

        return $email;
    }

    /** @return array<string, string> */
    private static function fields(string $email): array
    {
        return [
            'registration_form[displayName]' => 'M. Martin',
            'registration_form[email]' => $email,
            'registration_form[plainPassword]' => 'une phrase de passe solide',
        ];
    }
}
