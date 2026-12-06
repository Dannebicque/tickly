<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Entity\User;
use App\Repository\ExamRepository;
use App\Retention\ScanPurger;
use App\Scan\ScanStorage;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Conservation des scans : avertissement par e-mail et à l'écran, puis effacement des
 * fichiers et des images, les résultats de lecture restant.
 */
final class RetentionTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string UPLOADED = '2026-01-10 09:00';

    public function testWarnsThenErasesKeepingTheResults(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        [$file, $deposit] = $this->oldScans($teacher);
        $storage = static::getContainer()->get(ScanStorage::class);
        $path = $storage->path($file);
        $page = $file->getPages()->first();
        self::assertInstanceOf(ScanPage::class, $page);
        self::assertNotNull($storage->imagePath($page));

        // Trop tôt : rien
        $report = $this->purger()->run(new \DateTimeImmutable('2026-06-25 10:00'));
        self::assertSame(0, $report->teachersWarned);
        self::assertEmailCount(0);

        // 14 jours avant : un seul e-mail pour l'épreuve et le dépôt
        $report = $this->purger()->run(new \DateTimeImmutable('2026-06-26 10:00'));
        self::assertSame(1, $report->teachersWarned);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertEmailAddressContains($email, 'To', $teacher->getEmail());
        self::assertEmailHeaderSame($email, 'Subject', 'Tickly : des scans de copies seront effacés à partir du 10 juillet 2026');
        self::assertEmailTextBodyContains($email, 'Dérivation, contrôle 2 : 1 fichier, effacé à partir du 10 juillet 2026');
        self::assertEmailTextBodyContains($email, 'Dépôt « paquet.pdf »');
        self::assertEmailTextBodyContains($email, 'Ce qui reste : les réponses lues');
        self::assertFileExists($path);

        // Pas de second e-mail, et rien d'effacé avant la date
        $report = $this->purger()->run(new \DateTimeImmutable('2026-07-09 10:00'));
        self::assertSame([0, 0, 0], [$report->teachersWarned, $report->filesErased, $report->depositsErased]);

        $depositId = $deposit->getId();
        $report = $this->purger()->run(new \DateTimeImmutable('2026-07-10 10:00'));
        self::assertSame([1, 1], [$report->filesErased, $report->depositsErased]);
        self::assertFileDoesNotExist($path);
        $this->entityManager()->clear();
        $file = $this->entityManager()->find(ScanFile::class, $file->getId());
        self::assertNotNull($file);
        self::assertTrue($file->isErased());
        self::assertCount(1, $file->getPages(), 'Les résultats de lecture restent.');
        self::assertNull($file->getPages()->first() ? $file->getPages()->first()->getImage() : 'absente');
        self::assertNull($this->entityManager()->find(ScanDeposit::class, $depositId));

        $client->request('GET', '/epreuves/derivation/scans');
        self::assertAnySelectorTextContains('.files li', 'Fichier et images effacés le 10 juillet 2026');
        self::assertSelectorNotExists('.files li button:contains("Relire")');
    }

    public function testLateWarningStillGivesFourteenDays(): void
    {
        self::createLoggedInClient(withDemo: true, teacher: $teacher);
        [$file] = $this->oldScans($teacher);

        $this->purger()->run(new \DateTimeImmutable('2026-08-01 10:00'));
        self::assertEmailCount(1);
        $report = $this->purger()->run(new \DateTimeImmutable('2026-08-14 10:00'));
        self::assertSame(0, $report->filesErased);
        $report = $this->purger()->run(new \DateTimeImmutable('2026-08-15 10:00'));
        self::assertSame(1, $report->filesErased);
        self::assertTrue($file->isErased());
    }

    public function testSimulationChangesNothing(): void
    {
        self::createLoggedInClient(withDemo: true, teacher: $teacher);
        [$file] = $this->oldScans($teacher);

        $report = $this->purger()->run(new \DateTimeImmutable('2026-06-26 10:00'), simulate: true);
        self::assertSame(1, $report->teachersWarned);
        self::assertEmailCount(0);
        self::assertNull($file->getRetentionWarnedAt());
    }

    public function testScreensAnnounceTheErasure(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->oldScans($teacher, uploaded: new \DateTimeImmutable('-6 months +5 days'));
        // Pas encore d'avertissement envoyé : l'effacement attend 14 jours après lui
        $date = static fn (string $modify): string => (new \App\Twig\FormatExtension())->frDate(new \DateTimeImmutable($modify));

        $client->request('GET', '/epreuves/derivation/scans');
        self::assertAnySelectorTextContains('.alert', 'Des scans de cette épreuve seront effacés à partir du '.$date('+14 days'));
        $client->request('GET', '/depots');
        self::assertAnySelectorTextContains('.alert', 'Des fichiers déposés ici seront effacés à partir du '.$date('+14 days'));
    }

    /**
     * Un fichier de scans de « derivation » (fichier et image sur le disque) et un dépôt de l'accueil, déposés le 10 janvier.
     *
     * @return array{ScanFile, ScanDeposit}
     */
    private function oldScans(User $teacher, ?\DateTimeImmutable $uploaded = null): array
    {
        $entityManager = $this->entityManager();
        $storage = static::getContainer()->get(ScanStorage::class);
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'derivation');
        self::assertInstanceOf(Exam::class, $exam);
        foreach ($entityManager->getRepository(ScanFile::class)->findBy(['exam' => $exam]) as $old) {
            $entityManager->remove($old);
        }
        foreach ($entityManager->getRepository(ScanDeposit::class)->findBy(['owner' => $teacher]) as $old) {
            $entityManager->remove($old);
        }

        $file = $storage->newExamFile($exam, 'salle-B.pdf');
        $entityManager->persist($file);
        $entityManager->flush();
        $file->addPage(ScanPage::fromReading($file, ['filePage' => 1, 'status' => 'ok', 'copy' => 1, 'page' => 1, 'image' => '1-1.png']));
        $file->markRead();
        $deposit = new ScanDeposit($teacher, 'paquet.pdf', 'paquet.pdf');
        $entityManager->persist($deposit);
        $entityManager->flush();
        (new Filesystem())->dumpFile($storage->path($file), '%PDF');
        (new Filesystem())->dumpFile($storage->imagesDirectory($file).'/1-1.png', 'png');
        (new Filesystem())->dumpFile($storage->depositPath($deposit), '%PDF');

        $at = ($uploaded ?? new \DateTimeImmutable(self::UPLOADED))->format('Y-m-d H:i:s');
        $connection = $entityManager->getConnection();
        $connection->executeStatement('UPDATE scan_file SET uploaded_at = ? WHERE id = ?', [$at, $file->getId()]);
        $connection->executeStatement('UPDATE scan_deposit SET uploaded_at = ? WHERE id = ?', [$at, $deposit->getId()]);
        $entityManager->refresh($file);
        $entityManager->refresh($deposit);

        return [$file, $deposit];
    }

    private function purger(): ScanPurger
    {
        return static::getContainer()->get(ScanPurger::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
