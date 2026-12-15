<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Entity\User;
use App\Exam\ExamStep;
use App\Repository\ExamRepository;
use App\Scan\ReadScanFile;
use App\Scan\ReadScanFileHandler;
use App\Scan\ScanFileStatus;
use App\Scan\ScanReaderException;
use App\Scan\ScanStorage;
use App\Tests\Support\FakeScanReader;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

/**
 * Étape Scans : dépôt des fichiers, lecture (lecteur factice, transport synchrone), bilan,
 * nouvelle lecture et suppression.
 */
final class ScanTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string URL = '/epreuves/derivation/scans';

    public function testCopiesMustBeGeneratedFirst(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/thermo/scans');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert', 'Les copies ne sont pas encore générées');
        self::assertSelectorNotExists('form[name="scan_upload_form"]');
        self::assertSelectorTextContains('.files', 'Aucun fichier pour l\'instant.');
        // L'étape Scans est réelle : plus d'avertissement « données d'exemple »
        self::assertSelectorNotExists('.alert:contains("données d\'exemple")');
    }

    public function testUploadIsReadAndSummarized(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([
            self::page(1, 'ok', copy: 1, page: 1, boxes: 3, review: [['reason' => 'doubtful', 'kind' => 'answer', 'question' => 2, 'answer' => 1]]),
            self::page(2, 'ok', copy: 1, page: 2, boxes: 2),
            self::page(3, 'blank'),
            self::page(4, 'unidentified'),
        ]);

        $this->upload($client, [self::pdf('salle-B.pdf')]);

        self::assertResponseRedirects(self::URL, 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Fichier reçu : la lecture commence.');
        self::assertSelectorTextContains('.files li', 'salle-B.pdf');
        self::assertSelectorTextContains('.files li', '4 pages : 2 reconnues, 1 ignorée (énoncé ou page blanche), 1 non rattachée');
        self::assertSelectorTextContains('.files li .badge', 'Lu');
        self::assertSelectorTextContains('.kpis', '1 / 30');
        self::assertAnySelectorTextContains('.card li', '1 point à trancher');
        self::assertAnySelectorTextContains('.card li', 'salle-B.pdf page 4');
        self::assertAnySelectorTextContains('.card li', '1 page sans QR code');
        self::assertSelectorTextContains('.step-nav a.btn--primary[rel="next"]', 'Étape suivante : vérification');

        $exam = $this->exam($teacher);
        self::assertTrue($exam->isDone(ExamStep::Scans));
        $call = FakeScanReader::$calls[0];
        self::assertSame([$exam->getShuffleSeed(), $exam->getId()], [$call['seed'], $call['exam']]);
        self::assertFileExists($call['file']);
        self::assertStringEndsWith('.pdf', $call['file']);
        self::assertStringContainsString('/var/test/scans/'.$exam->getId().'/', $call['file']);
        self::assertSame($this->layoutPath($exam), $call['layout']);
    }

    public function testMissingPagesAreListedAndCompletedByANewUpload(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        // 3 copies de 2 pages à cases, puis un verso sans case
        (new Filesystem())->dumpFile($this->layoutPath($this->exam($teacher)), (string) json_encode([
            'copies' => [['copy' => '0001', 'page' => 1], ['copy' => '0002', 'page' => 4], ['copy' => '0003', 'page' => 7]],
            'boxes' => [['page' => 1], ['page' => 2], ['page' => 4], ['page' => 5], ['page' => 7], ['page' => 8]],
        ]));
        FakeScanReader::willReturn([
            self::page(1, 'ok', copy: 1, page: 1),
            self::page(2, 'ok', copy: 1, page: 2),
            self::page(3, 'ok', copy: 2, page: 1),
        ]);
        $this->upload($client, [self::pdf('salle-A.pdf')]);
        $client->followRedirect();

        self::assertAnySelectorTextContains('#pages-manquantes', '1 page manquante ou illisible sur 1 copie');
        self::assertAnySelectorTextContains('#pages-manquantes li', 'Copie n° 2 : page 2 manquante');
        self::assertSelectorTextContains('details summary', '1 copie sans aucune page reçue');
        self::assertSelectorTextContains('details', 'n° 3');

        FakeScanReader::willReturn([self::page(1, 'ok', copy: 2, page: 2)]);
        $this->upload($client, [self::pdf('page-retrouvee.pdf')]);
        $client->followRedirect();

        self::assertSelectorNotExists('#pages-manquantes');
        self::assertSelectorTextContains('.kpis', '2 / 30');
        self::assertSelectorCount(2, '.files li .badge');
    }

    public function testUnreadableFileCanBeReadAgain(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn(ScanReaderException::unreadable('PDF illisible : abime.pdf'));

        $this->upload($client, [self::pdf('abime.pdf')]);
        $crawler = $client->followRedirect();

        self::assertSelectorTextContains('.files li .badge', 'Illisible');
        self::assertSelectorTextContains('.files li .note', 'PDF illisible : abime.pdf');

        FakeScanReader::willReturn([self::page(1, 'ok', copy: 2, page: 1)]);
        $client->submit($crawler->selectButton('Relire le fichier abime.pdf')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.files li .badge', 'Lu');
        self::assertSelectorTextContains('.files li .note', '1 page, reconnue');
    }

    public function testOnlyPdfAndImagesAreAccepted(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        $text = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($text, 'Ceci n\'est pas un scan.');

        $this->upload($client, [new UploadedFile($text, 'notes.txt', 'text/plain', null, true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertAnySelectorTextContains('[role="alert"]', 'Le fichier "notes.txt" n\'est ni un PDF, ni une image JPEG ou PNG.');
        self::assertSelectorExists('input#scan_upload_form_files[aria-invalid="true"]');
        self::assertSame([], FakeScanReader::$calls);

        $this->upload($client, []);
        self::assertResponseStatusCodeSame(422);
        self::assertAnySelectorTextContains('[role="alert"]', 'Choisissez au moins un fichier de scans.');
    }

    public function testDeletingAFileRemovesItsPages(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([self::page(1, 'ok', copy: 1, page: 1)]);
        $this->upload($client, [self::pdf('en-double.pdf')]);
        $crawler = $client->followRedirect();
        $stored = FakeScanReader::$calls[0]['file'];

        $client->submit($crawler->selectButton('Supprimer le fichier en-double.pdf')->form());
        $client->followRedirect();

        self::assertSelectorTextContains('.alert--ok', 'Fichier « en-double.pdf » supprimé');
        self::assertSelectorTextContains('.files', 'Aucun fichier pour l\'instant.');
        self::assertFileDoesNotExist($stored);
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(ScanFile::class)->count(['exam' => $this->exam($teacher)]));
    }

    public function testAnotherTeacherCannotTouchTheFiles(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([]);
        $this->upload($client, [self::pdf('salle-A.pdf')]);
        $file = static::getContainer()->get(EntityManagerInterface::class)->getRepository(ScanFile::class)->findOneBy(['exam' => $this->exam($teacher)]);
        self::assertNotNull($file);

        $client->loginUser(self::createTeacher('M. Martin'));
        $client->request('POST', \sprintf('%s/%d/supprimer', self::URL, $file->getId()), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingTheExamRemovesItsScans(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([self::page(1, 'ok', copy: 1, page: 1, image: 'p1.png', review: [['reason' => 'doubtful', 'kind' => 'answer', 'question' => 1, 'answer' => 1]])]);
        $this->upload($client, [self::pdf('salle-A.pdf')]);
        $directory = \dirname(FakeScanReader::$calls[0]['file']);
        self::assertDirectoryExists($directory.'/pages');
        $exam = $this->exam($teacher);
        $layout = $this->layoutPath($exam);
        $examId = $exam->getId();

        // Le récapitulatif annonce les scans emportés
        $crawler = $client->request('GET', '/epreuves/derivation/supprimer');
        self::assertSelectorTextContains('.card--danger', '1 fichier de scans (1 page lue)');
        self::assertSelectorTextContains('.card--danger', 'les notes et les copies annotées');
        self::assertSelectorExists('.alert a[href="/epreuves/derivation/notes"]');

        $client->submit($crawler->selectButton('Supprimer définitivement l\'épreuve')->form(), ['delete_exam_form[title]' => $exam->getTitle()]);

        self::assertResponseRedirects('/epreuves', 303);
        self::assertDirectoryDoesNotExist($directory);
        self::assertFileDoesNotExist($layout);
        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM scan_file WHERE exam_id = ?', [$examId]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM subject_item WHERE exam_id = ?', [$examId]));
    }

    public function testExamDeletedDuringTheReadingLeavesNoFiles(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([]);
        $this->upload($client, [self::pdf('salle-A.pdf')]);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $exam = $this->exam($teacher);
        $file = $entityManager->getRepository(ScanFile::class)->findOneBy(['exam' => $exam]);
        self::assertNotNull($file);
        $file->requeue();
        $entityManager->flush();
        $directory = \dirname(static::getContainer()->get(ScanStorage::class)->path($file));

        // Le worker lit pendant que l'enseignant supprime l'épreuve (autre requête, autre mémoire Doctrine)
        FakeScanReader::willReturn([self::page(1, 'ok', copy: 1, page: 1, image: 'p1.png', review: [['reason' => 'doubtful', 'kind' => 'answer', 'question' => 1, 'answer' => 1]])]);
        FakeScanReader::$whileReading = static function () use ($entityManager, $exam, $directory): void {
            $entityManager->getConnection()->executeStatement('DELETE FROM exam WHERE id = ?', [$exam->getId()]);
            (new Filesystem())->remove($directory);
        };
        static::getContainer()->get(ReadScanFileHandler::class)(new ReadScanFile((int) $file->getId()));

        // Les images écrites par le lecteur ne restent pas sur le disque
        self::assertDirectoryDoesNotExist($directory);
        // Message resté dans la file : sans fichier, il ne fait plus rien
        static::getContainer()->get(ReadScanFileHandler::class)(new ReadScanFile((int) $file->getId()));
        self::assertDirectoryDoesNotExist($directory);
    }

    public function testUnavailableReaderKeepsTheFileQueued(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([]);
        $this->upload($client, [self::pdf('salle-A.pdf')]);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $file = $entityManager->getRepository(ScanFile::class)->findOneBy(['exam' => $this->exam($teacher)]);
        self::assertNotNull($file);
        $file->requeue();
        $entityManager->flush();

        FakeScanReader::willReturn(ScanReaderException::unavailable('Vérifiez que le conteneur « scanner » est démarré.'));
        try {
            static::getContainer()->get(ReadScanFileHandler::class)(new ReadScanFile((int) $file->getId()));
            self::fail('Messenger doit réessayer plus tard.');
        } catch (RecoverableMessageHandlingException) {
        }

        $entityManager->refresh($file);
        self::assertSame(ScanFileStatus::Queued, $file->getStatus());
        self::assertStringContainsString('ne répond pas', (string) $file->getError());
    }

    public function testOutdatedCopiesStopTheReading(): void
    {
        $client = $this->clientWithPrintedCopies($teacher);
        FakeScanReader::willReturn([]);
        $this->upload($client, [self::pdf('salle-A.pdf')]);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $file = $entityManager->getRepository(ScanFile::class)->findOneBy(['exam' => $this->exam($teacher)]);
        self::assertNotNull($file);
        $file->requeue();
        $file->getExam()->markCopiesOutdated();
        $entityManager->flush();

        static::getContainer()->get(ReadScanFileHandler::class)(new ReadScanFile((int) $file->getId()));

        self::assertSame(ScanFileStatus::Failed, $file->getStatus());
        self::assertStringContainsString('Les copies ont changé', (string) $file->getError());
        self::assertCount(1, FakeScanReader::$calls);
        $client->request('GET', self::URL);
        self::assertAnySelectorTextContains('.alert', 'Les copies ne sont plus à jour');
    }

    /**
     * Épreuve « derivation » dont les copies sont générées (position des cases écrite à la main, sans Typst).
     *
     * @param-out User $teacher
     */
    private function clientWithPrintedCopies(?User &$teacher = null): KernelBrowser
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        FakeScanReader::willReturn([]);
        $exam = $this->exam($teacher);
        $exam->markCopiesGenerated();
        // Les scans d'exemple du compte de démonstration sont retirés : chaque test part de zéro
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($entityManager->getRepository(ScanFile::class)->findBy(['exam' => $exam]) as $file) {
            $entityManager->remove($file);
        }
        $entityManager->flush();
        (new Filesystem())->dumpFile($this->layoutPath($exam), '{"boxes": [], "copies": []}');

        return $client;
    }

    /** @param list<UploadedFile> $files */
    private function upload(KernelBrowser $client, array $files): void
    {
        $crawler = $client->request('GET', self::URL);
        $token = $crawler->filter('input[name="scan_upload_form[_token]"]')->attr('value');
        $client->request('POST', self::URL, ['scan_upload_form' => ['_token' => $token]], ['scan_upload_form' => ['files' => $files]]);
    }

    private static function pdf(string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /**
     * Une page comme la renvoie tickly_scanner.
     *
     * @param list<array<string, mixed>> $review
     *
     * @return array<string, mixed>
     */
    private static function page(int $filePage, string $status, ?int $copy = null, ?int $page = null, int $boxes = 0, array $review = [], ?string $image = null): array
    {
        return [
            'file' => 'scan.pdf', 'filePage' => $filePage, 'status' => $status, 'copy' => $copy, 'page' => $page,
            'boxes' => array_fill(0, $boxes, ['kind' => 'answer', 'state' => 'empty', 'fill' => 0.0, 'confidence' => 1.0]),
            'review' => $review, 'confidence' => 'ok' === $status ? 0.9 : null, 'image' => $image,
        ];
    }

    private function layoutPath(Exam $exam): string
    {
        return \sprintf('%s/%d.layout.json', static::getContainer()->getParameter('app.copies_dir'), $exam->getId());
    }

    private function exam(User $owner): Exam
    {
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, 'derivation');
        self::assertNotNull($exam);

        return $exam;
    }
}
