<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Deposit\SortScanDeposit;
use App\Deposit\SortScanDepositHandler;
use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Entity\ScanFile;
use App\Entity\User;
use App\Print\PageCode;
use App\Repository\ExamRepository;
use App\Scan\ScanFileStatus;
use App\Scan\ScanReaderException;
use App\Tests\Support\FakeScanReader;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

/**
 * Dépôt de scans depuis l'accueil : tri des pages par QR code (lecteur factice, transport
 * synchrone), file « à rattacher à la main », écarter, retirer, cloisonnement des comptes.
 */
final class ScanDepositTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string URL = '/depots';

    public function testHomeOffersTheDropzone(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('form[action="%s"] input[type="file"][multiple]', self::URL));
        self::assertSelectorTextContains('#deposer-titre', 'Déposer des scans');
        // Dépôt d'exemple : deux pages attendent
        self::assertSelectorTextContains('.panel a[href="/depots"]', '2 pages à rattacher à la main');
    }

    public function testDemoQueueWithoutPrintedCopies(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', self::URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.deposit-page');
        self::assertSelectorTextContains('.alert--info', 'Aucune de vos épreuves n\'a de copies imprimées à jour');
        self::assertSelectorNotExists('.deposit-page select');
        self::assertSelectorTextContains('.files li', '7 pages : 4 pour Dérivation');
    }

    public function testPagesJoinTheirExamByQrCode(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        $exam = $this->exam($teacher);
        $this->sortedDeposit($exam);
        $this->upload($client);

        self::assertResponseRedirects(self::URL, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Fichier reçu : chaque page va rejoindre son épreuve.');
        self::assertSelectorTextContains('.files li', 'paquet.pdf');
        self::assertSelectorTextContains('.files li', '5 pages : 2 pour '.$exam->getTitle().', 1 ignorée (page blanche ou énoncé), 2 à rattacher à la main');
        self::assertSelectorTextContains('.files li .badge', 'Trié');

        // Pages 1 et 2 : un nouveau fichier de l'épreuve, lu comme un dépôt ordinaire
        self::assertCount(1, FakeScanReader::$splits);
        self::assertSame([1, 2], array_column(FakeScanReader::$splits[0]['pages'], 'page'));
        $file = $this->entityManager()->getRepository(ScanFile::class)->findOneBy(['exam' => $exam]);
        self::assertNotNull($file);
        self::assertSame('paquet.pdf', $file->getOriginalName());
        self::assertSame(FakeScanReader::$splits[0]['output'], FakeScanReader::$calls[0]['file']);
        self::assertNull(FakeScanReader::$calls[0]['forced']);

        // Page 4 (QR illisible) et page 5 (clé fausse) attendent, avec leur aperçu
        self::assertSelectorCount(2, '.deposit-page');
        self::assertAnySelectorTextContains('.deposit-page', 'QR code illisible');
        self::assertAnySelectorTextContains('.deposit-page', 'QR code d\'une épreuve introuvable dans votre compte, copie n° 3 page 1 d\'après le QR code');
        $deposit = $this->deposit($teacher);
        self::assertNull($deposit->page(1)['thumb'] ?? null, 'Les aperçus des pages rattachées sont effacés.');
        self::assertNotNull($deposit->page(1));
        $client->request('GET', \sprintf('%s/%d/pages/4.png', self::URL, $deposit->getId()));
        self::assertResponseIsSuccessful();
        self::assertSame(FakeScanReader::PNG, $client->getInternalResponse()->getContent());
        $client->request('GET', \sprintf('%s/%d/pages/1.png', self::URL, $deposit->getId()));
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/epreuves');
        self::assertSelectorTextContains('.panel a[href="/depots"]', '2 pages à rattacher à la main');
    }

    public function testPageAttachedByHandIsReadWithoutItsQrCode(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        $exam = $this->exam($teacher);
        $this->sortedDeposit($exam);
        $this->upload($client);
        $deposit = $this->deposit($teacher);
        FakeScanReader::willReturn([['filePage' => 1, 'status' => 'ok', 'copy' => 2, 'page' => 1, 'boxes' => [], 'review' => []]]);

        // Page 3 : la copie n'en a que 2
        $this->attach($client, $deposit, 4, ['exam' => $exam->getId(), 'copy' => 2, 'page' => 3]);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--err', 'La copie n° 2 de « '.$exam->getTitle().' » a 2 pages : choisissez une page entre 1 et 2.');
        $this->attach($client, $deposit, 4, ['exam' => $exam->getId(), 'copy' => 31, 'page' => 1]);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--err', 'n\'a pas de copie n° 31');
        self::assertCount(1, FakeScanReader::splits(), 'Rien n\'est envoyé à l\'épreuve tant que la page est refusée.');

        $this->attach($client, $deposit, 4, ['exam' => $exam->getId(), 'copy' => 2, 'page' => 1]);
        self::assertResponseRedirects(self::URL, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Page rattachée à « '.$exam->getTitle().' », copie n° 2 : la lecture commence.');
        self::assertSelectorCount(1, '.deposit-page');
        self::assertSame(['copy' => 2, 'page' => 1], FakeScanReader::$calls[0]['forced']);
        self::assertSame([['file' => FakeScanReader::splits()[0]['pages'][0]['file'], 'page' => 4]], FakeScanReader::splits()[1]['pages']);
        $file = $this->entityManager()->getRepository(ScanFile::class)->findOneBy(['originalName' => 'paquet.pdf, page 4']);
        self::assertNotNull($file);
        self::assertSame(ScanFileStatus::Done, $file->getStatus());
        self::assertSame([2], $file->getPages()->map(static fn ($page): ?int => $page->getCopyNumber())->getValues());

        // Déjà traitée
        $this->attach($client, $deposit, 4, ['exam' => $exam->getId(), 'copy' => 2, 'page' => 1]);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--info', 'Cette page a déjà été traitée.');
    }

    public function testPageCanBeDismissedAndDepositRemoved(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        $exam = $this->exam($teacher);
        $this->sortedDeposit($exam);
        $this->upload($client);
        $deposit = $this->deposit($teacher);
        $thumbs = static::getContainer()->getParameter('app.scans_dir').'/depots/'.$teacher->getId().'/vignettes/'.$deposit->getId();
        self::assertFileExists($thumbs.'/5.png');

        $this->attach($client, $deposit, 5, ['dismiss' => '1']);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Page 5 de « paquet.pdf » écartée.');
        self::assertFileDoesNotExist($thumbs.'/5.png');
        self::assertSelectorTextContains('.files li', '1 écartée');

        $crawler = $client->getCrawler();
        $client->submit($crawler->selectButton('Retirer le fichier paquet.pdf')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Les pages déjà rattachées restent dans leur épreuve.');
        self::assertDirectoryDoesNotExist($thumbs);
        self::assertSame(0, $this->entityManager()->getRepository(ScanDeposit::class)->count(['owner' => $teacher]));
        self::assertSame(1, $this->entityManager()->getRepository(ScanFile::class)->count(['exam' => $exam]));
    }

    public function testAnotherTeacherCannotTouchTheDeposit(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        $this->sortedDeposit($this->exam($teacher));
        $this->upload($client);
        $deposit = $this->deposit($teacher);

        $client->loginUser(self::createTeacher('M. Martin'));
        $client->request('GET', \sprintf('%s/%d/pages/4.png', self::URL, $deposit->getId()));
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', \sprintf('%s/%d/pages/4', self::URL, $deposit->getId()), ['_token' => 'x', 'dismiss' => '1']);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', \sprintf('%s/%d/supprimer', self::URL, $deposit->getId()), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', self::URL);
        self::assertSelectorTextContains('.files', 'Aucun fichier pour l\'instant.');
    }

    public function testPagesOfAnotherTeachersExamStayInTheQueue(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        $other = self::createTeacher('M. Martin');
        $foreign = new Exam($other);
        $foreign->setTitle('Épreuve d\'un collègue');
        $this->entityManager()->persist($foreign);
        $this->entityManager()->flush();

        FakeScanReader::willSort([
            ['filePage' => 1, 'qr' => PageCode::content((int) $foreign->getId(), $foreign->getShuffleSeed(), 1, 1), 'markers' => 4, 'thumb' => '1.png'],
        ]);
        $this->upload($client);

        self::assertSame([], FakeScanReader::$splits);
        self::assertSame(0, $this->entityManager()->getRepository(ScanFile::class)->count(['exam' => $foreign]));
        $client->followRedirect();
        self::assertSelectorCount(1, '.deposit-page');
        self::assertSelectorTextNotContains('.deposit-page', 'collègue');
    }

    public function testUnavailableReaderKeepsTheDepositQueued(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willSort(ScanReaderException::unavailable('Vérifiez que le conteneur « scanner » est démarré.'));
        try {
            $this->upload($client);
        } catch (\Throwable) {
        }
        $deposit = $this->deposit($teacher);
        $deposit->requeue();
        $this->entityManager()->flush();

        try {
            static::getContainer()->get(SortScanDepositHandler::class)(new SortScanDeposit((int) $deposit->getId()));
            self::fail('Messenger doit réessayer plus tard.');
        } catch (RecoverableMessageHandlingException) {
        }
        $this->entityManager()->refresh($deposit);
        self::assertSame(ScanFileStatus::Queued, $deposit->getStatus());
        self::assertStringContainsString('ne répond pas', (string) $deposit->getError());

        FakeScanReader::willSort(ScanReaderException::unreadable('PDF illisible : paquet.pdf'));
        static::getContainer()->get(SortScanDepositHandler::class)(new SortScanDeposit((int) $deposit->getId()));
        self::assertSame(ScanFileStatus::Failed, $deposit->getStatus());
        $client->request('GET', self::URL);
        self::assertSelectorTextContains('.files li', 'PDF illisible : paquet.pdf');
        self::assertSelectorExists('.files li button:contains("Relire")');
    }

    /**
     * Épreuve « derivation » dont les copies sont générées : deux copies de deux pages.
     *
     * @param-out User $teacher
     */
    private function clientWithPrintedCopies(?User &$teacher = null): KernelBrowser
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        FakeScanReader::willReturn([]);
        $exam = $this->exam($teacher);
        $exam->markCopiesGenerated();
        // Les scans et le dépôt d'exemple du compte de démonstration sont retirés : chaque test part de zéro
        foreach ($this->entityManager()->getRepository(ScanFile::class)->findBy(['exam' => $exam]) as $file) {
            $this->entityManager()->remove($file);
        }
        foreach ($this->entityManager()->getRepository(ScanDeposit::class)->findBy(['owner' => $teacher]) as $deposit) {
            $this->entityManager()->remove($deposit);
        }
        $this->entityManager()->flush();
        $box = static fn (int $page): array => ['kind' => 'answer', 'page' => $page, 'x' => 20, 'y' => 40, 'w' => 4];
        (new Filesystem())->dumpFile(
            \sprintf('%s/%d.layout.json', static::getContainer()->getParameter('app.copies_dir'), $exam->getId()),
            (string) json_encode(['boxes' => array_map($box, [1, 2, 3, 4]), 'copies' => [['copy' => '0001', 'page' => 1], ['copy' => '0002', 'page' => 3]]]),
        );

        return $client;
    }

    /** Ce que le lecteur trouve dans « paquet.pdf ». */
    private function sortedDeposit(Exam $exam): void
    {
        $qr = static fn (int $copy, int $page): string => PageCode::content((int) $exam->getId(), $exam->getShuffleSeed(), $copy, $page);
        FakeScanReader::willSort([
            ['filePage' => 1, 'qr' => $qr(1, 1), 'markers' => 4, 'thumb' => '1.png'],
            ['filePage' => 2, 'qr' => $qr(1, 2), 'markers' => 4, 'thumb' => '2.png'],
            ['filePage' => 3, 'qr' => null, 'markers' => 0, 'thumb' => null],
            ['filePage' => 4, 'qr' => null, 'markers' => 4, 'thumb' => '4.png'],
            // Bonne épreuve, mauvaise clé : refusée
            ['filePage' => 5, 'qr' => \sprintf('TK1:E%d:C3:P1:000000', $exam->getId()), 'markers' => 3, 'thumb' => '5.png'],
        ]);
    }

    private function upload(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', self::URL);
        $token = $crawler->filter('input[name="scan_upload_form[_token]"]')->attr('value');
        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
        $client->request('POST', self::URL, ['scan_upload_form' => ['_token' => $token]], ['scan_upload_form' => ['files' => [new UploadedFile($path, 'paquet.pdf', 'application/pdf', null, true)]]]);
    }

    /** @param array<string, int|string|null> $fields */
    private function attach(KernelBrowser $client, ScanDeposit $deposit, int $filePage, array $fields): void
    {
        $crawler = $client->request('GET', self::URL);
        $token = $crawler->filter(\sprintf('form[action$="/%d/pages/%d"] input[name="_token"]', $deposit->getId(), $filePage));
        $client->request('POST', \sprintf('%s/%d/pages/%d', self::URL, $deposit->getId(), $filePage), [
            '_token' => $token->count() > 0 ? $token->attr('value') : 'absent',
            ...$fields,
        ]);
    }

    private function deposit(User $owner): ScanDeposit
    {
        $deposit = $this->entityManager()->getRepository(ScanDeposit::class)->findOneBy(['owner' => $owner]);
        self::assertNotNull($deposit);
        $this->entityManager()->refresh($deposit);

        return $deposit;
    }

    private function exam(User $owner): Exam
    {
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, 'derivation');
        self::assertNotNull($exam);

        return $exam;
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
