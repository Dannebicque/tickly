<?php

declare(strict_types=1);

namespace App\Retention;

use App\Entity\ScanDeposit;
use App\Entity\ScanFile;
use App\Entity\User;
use App\Mail\TicklyEmail;
use App\Repository\ScanDepositRepository;
use App\Repository\ScanFileRepository;
use App\Scan\ScanStorage;
use App\Twig\FormatExtension;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Applique la durée de conservation des scans (ScanRetention), une fois par jour.
 *
 * 1. Prévient chaque enseignant dont des scans seront bientôt effacés : un seul e-mail, qui
 *    liste les épreuves concernées. Sans e-mail parti, rien n'est effacé.
 * 2. Efface les fichiers arrivés au terme : fichier déposé et images des pages pour les scans
 *    d'une épreuve (les résultats de lecture restent), dépôt entier pour ceux de l'accueil.
 */
final readonly class ScanPurger
{
    public function __construct(
        private ScanFileRepository $files,
        private ScanDepositRepository $deposits,
        private ScanStorage $storage,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
    ) {
    }

    public function run(\DateTimeImmutable $now = new \DateTimeImmutable(), bool $simulate = false): PurgeReport
    {
        $report = new PurgeReport();

        foreach ($this->files->toErase(ScanRetention::eraseBefore($now), ScanRetention::warnedBefore($now)) as $file) {
            ++$report->filesErased;
            if (!$simulate) {
                $this->storage->remove($file);
                $file->markErased($now);
            }
        }
        foreach ($this->deposits->toErase(ScanRetention::eraseBefore($now), ScanRetention::warnedBefore($now)) as $deposit) {
            ++$report->depositsErased;
            if (!$simulate) {
                $this->storage->removeDeposit($deposit);
                $this->entityManager->remove($deposit);
            }
        }
        if (!$simulate) {
            $this->entityManager->flush();
        }

        /** @var array<int, array{owner: User, files: list<ScanFile>, deposits: list<ScanDeposit>}> $byOwner */
        $byOwner = [];
        foreach ($this->files->toWarn(ScanRetention::warnBefore($now)) as $file) {
            $owner = $file->getExam()->getOwner();
            $byOwner[(int) $owner->getId()] ??= ['owner' => $owner, 'files' => [], 'deposits' => []];
            $byOwner[(int) $owner->getId()]['files'][] = $file;
        }
        foreach ($this->deposits->toWarn(ScanRetention::warnBefore($now)) as $deposit) {
            $owner = $deposit->getOwner();
            $byOwner[(int) $owner->getId()] ??= ['owner' => $owner, 'files' => [], 'deposits' => []];
            $byOwner[(int) $owner->getId()]['deposits'][] = $deposit;
        }

        foreach ($byOwner as $group) {
            ++$report->teachersWarned;
            if ($simulate) {
                continue;
            }
            try {
                $this->mailer->send($this->warningEmail($group['owner'], $group['files'], $group['deposits'], $now));
            } catch (TransportExceptionInterface $e) {
                // Rien n'est marqué : l'avertissement repart demain, et l'effacement attend
                $this->logger->error('Avertissement de conservation non envoyé à {email} : {error}', ['email' => $group['owner']->getEmail(), 'error' => $e->getMessage()]);
                --$report->teachersWarned;
                ++$report->warningsFailed;
                continue;
            }
            foreach ($group['files'] as $file) {
                $file->markRetentionWarned($now);
            }
            foreach ($group['deposits'] as $deposit) {
                $deposit->markRetentionWarned($now);
            }
            $this->entityManager->flush();
        }

        return $report;
    }

    /**
     * L'avertissement envoyé à un enseignant (aussi pour la prévisualisation).
     *
     * @param list<ScanFile>    $files
     * @param list<ScanDeposit> $deposits
     */
    public function warningEmail(User $owner, array $files, array $deposits, \DateTimeImmutable $now): TemplatedEmail
    {
        $exams = [];
        foreach ($files as $file) {
            $exam = $file->getExam();
            $exams[(int) $exam->getId()] ??= ['exam' => $exam, 'files' => 0, 'erasesAt' => null];
            ++$exams[(int) $exam->getId()]['files'];
            $erasesAt = ScanRetention::erasesAt($file->getUploadedAt(), $now);
            $current = $exams[(int) $exam->getId()]['erasesAt'];
            $exams[(int) $exam->getId()]['erasesAt'] = null === $current || $erasesAt < $current ? $erasesAt : $current;
        }
        $first = min(array_map(
            static fn (ScanFile|ScanDeposit $f): \DateTimeImmutable => ScanRetention::erasesAt($f->getUploadedAt(), $now),
            [...$files, ...$deposits],
        ));

        return TicklyEmail::transactional(
            new Address($owner->getEmail(), $owner->getDisplayName()),
            'Des scans de copies seront effacés à partir du '.(new FormatExtension())->frDate($first),
            'retention_warning',
            [
                'owner' => $owner,
                'exams' => array_values($exams),
                'deposits' => $deposits,
                'first' => $first,
                'months' => ScanRetention::MONTHS,
            ],
        );
    }
}
