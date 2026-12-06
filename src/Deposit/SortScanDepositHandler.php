<?php

declare(strict_types=1);

namespace App\Deposit;

use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Print\PageCode;
use App\Repository\ExamRepository;
use App\Scan\ReadScanFile;
use App\Scan\ScanReader;
use App\Scan\ScanReaderException;
use App\Scan\ScanStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Trie un dépôt de l'accueil : chaque page rejoint son épreuve par son QR code.
 *
 * Seules les épreuves du déposant sont candidates, et la clé du QR code est vérifiée avec la
 * graine de l'épreuve. Les pages d'une même épreuve forment un nouveau fichier de scans de
 * cette épreuve, lu ensuite comme un dépôt ordinaire. Les autres pages attendent dans la file
 * « à rattacher à la main » ; les pages blanches sont ignorées.
 */
#[AsMessageHandler]
final readonly class SortScanDepositHandler
{
    /** Format seul, sans vérifier la clé : de quelle épreuve la page se dit-elle ? */
    private const string QR_PATTERN = '/^TK1:E(\d{1,10}):C(\d{1,5}):P(\d{1,3}):/';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ExamRepository $exams,
        private ScanStorage $storage,
        private ScanReader $reader,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SortScanDeposit $message): void
    {
        $deposit = $this->entityManager->find(ScanDeposit::class, $message->depositId);
        if (null === $deposit || !$deposit->getStatus()->isPending()) {
            return;
        }
        $deposit->startSorting();
        $this->entityManager->flush();

        $written = [];
        try {
            $sorted = $this->reader->sort($this->storage->depositPath($deposit), $this->storage->thumbsDirectory($deposit));
            [$pages, $groups] = $this->classify($deposit, $sorted);
            $files = [];
            foreach ($groups as $group) {
                $file = $this->storage->newExamFile($group['exam'], $deposit->getOriginalName());
                $written[] = $path = $this->storage->path($file);
                $this->reader->split(array_map(fn (int $n): array => ['file' => $this->storage->depositPath($deposit), 'page' => $n], $group['pages']), $path);
                $this->entityManager->persist($file);
                $files[] = $file;
            }
        } catch (ScanReaderException $e) {
            (new Filesystem())->remove($written);
            if (!$e->isFileProblem()) {
                $deposit->requeue($e->getMessage());
                $this->entityManager->flush();

                throw new RecoverableMessageHandlingException($e->getMessage(), previous: $e);
            }
            $deposit->markFailed($e->getMessage());
            $this->entityManager->flush();

            return;
        }

        $deposit->markSorted($pages);
        $this->entityManager->flush();
        foreach ($files as $file) {
            $this->bus->dispatch(new ReadScanFile((int) $file->getId()));
        }
    }

    /**
     * @param list<array<string, mixed>> $sorted réponse du lecteur
     *
     * @return array{0: list<array{filePage: int, state: string, reason: string|null, exam: int|null, copy: int|null, page: int|null, thumb: string|null}>, 1: list<array{exam: Exam, pages: non-empty-list<int>}>}
     */
    private function classify(ScanDeposit $deposit, array $sorted): array
    {
        $exams = [];
        foreach ($this->exams->findByOwner($deposit->getOwner()) as $exam) {
            $exams[(int) $exam->getId()] = $exam;
        }

        $pages = [];
        $groups = [];
        foreach ($sorted as $result) {
            $filePage = \is_int($result['filePage'] ?? null) ? $result['filePage'] : 0;
            $qr = \is_string($result['qr'] ?? null) ? $result['qr'] : null;
            $thumb = \is_string($result['thumb'] ?? null) ? $result['thumb'] : null;
            $markers = \is_int($result['markers'] ?? null) ? $result['markers'] : 0;

            if (null === $qr) {
                $pages[] = 0 === $markers
                    ? ScanDeposit::newPage($filePage, DepositPageState::Blank)
                    : ScanDeposit::newPage($filePage, DepositPageState::Pending, PendingReason::Unreadable, thumb: $thumb);
                continue;
            }

            $claimed = preg_match(self::QR_PATTERN, $qr, $m) ? $exams[(int) $m[1]] ?? null : null;
            $code = null !== $claimed ? PageCode::parse($qr, $claimed->getShuffleSeed()) : null;
            if (null === $claimed || null === $code) {
                // Copie et page lisibles dans le QR : proposées pour le rattachement à la main
                $pages[] = ScanDeposit::newPage($filePage, DepositPageState::Pending, PendingReason::Unknown, copy: isset($m[2]) ? (int) $m[2] : null, page: isset($m[3]) ? (int) $m[3] : null, thumb: $thumb);
                continue;
            }

            $pages[] = ScanDeposit::newPage($filePage, DepositPageState::Attached, exam: $code['exam'], copy: $code['copy'], page: $code['page']);
            $this->storage->removeThumb($deposit, $thumb);
            $groups[$code['exam']] ??= ['exam' => $claimed, 'pages' => []];
            $groups[$code['exam']]['pages'][] = $filePage;
        }

        return [$pages, array_values($groups)];
    }
}
