<?php

declare(strict_types=1);

namespace App\Deposit;

use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Print\CopyBuilder;
use App\Print\CopyGenerator;
use App\Scan\ReadScanFile;
use App\Scan\ScanReader;
use App\Scan\ScanReaderException;
use App\Scan\ScanStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Rattache à la main une page de la file d'attente : l'enseignant dit de quelle épreuve,
 * de quelle copie et de quelle page il s'agit. La page devient un fichier de scans de
 * l'épreuve, lu sans son QR code (ScanFile::force).
 */
final readonly class PageAttacher
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ScanStorage $storage,
        private ScanReader $reader,
        private CopyGenerator $copies,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * Pages de chaque copie, d'après la mise en page des copies imprimées ; null si elles ne sont plus à jour.
     *
     * @return array<int, int>|null numéro de copie => nombre de pages
     */
    public function pagesPerCopy(Exam $exam): ?array
    {
        $path = $this->copies->storedLayout($exam);
        $layout = null !== $path ? json_decode((string) file_get_contents($path), true) : null;
        if (!\is_array($layout) || !\is_array($layout['copies'] ?? null) || !\is_array($layout['boxes'] ?? null)) {
            return null;
        }

        $starts = [];
        foreach ($layout['copies'] as $copy) {
            // Typst donne le numéro de copie tel qu'imprimé (« 0012 ») : comme scanner/tickly_scanner/layout.py
            if (\is_array($copy) && is_numeric($copy['copy'] ?? null) && is_numeric($copy['page'] ?? null)) {
                $starts[(int) $copy['page']] = (int) $copy['copy'];
            }
        }
        if ([] === $starts) {
            return null;
        }
        ksort($starts);
        $counts = array_fill_keys(array_values($starts), 1);
        foreach ($layout['boxes'] as $box) {
            $absolute = \is_array($box) && is_numeric($box['page'] ?? null) ? (int) $box['page'] : 0;
            $copy = null;
            $first = 0;
            foreach ($starts as $start => $number) {
                if ($start > $absolute) {
                    break;
                }
                [$first, $copy] = [$start, $number];
            }
            if (null !== $copy) {
                $counts[$copy] = max($counts[$copy], $absolute - $first + 1);
            }
        }

        return $counts;
    }

    /**
     * @return string|null le problème à signaler à l'enseignant, ou null si la page est rattachée
     */
    public function attach(ScanDeposit $deposit, int $filePage, Exam $exam, int $copy, int $page): ?string
    {
        if ($exam->getOwner() !== $deposit->getOwner()) {
            return 'Épreuve introuvable.';
        }
        $pages = $this->pagesPerCopy($exam);
        if (null === $pages) {
            return \sprintf('Les copies de « %s » ne sont plus à jour : cette page ne peut plus être lue avec elles.', $exam->getTitle());
        }
        if ($copy < 1 || $copy > CopyBuilder::copyCount($exam) || !isset($pages[$copy])) {
            return \sprintf('« %s » n\'a pas de copie n° %d.', $exam->getTitle(), $copy);
        }
        if ($page < 1 || $page > $pages[$copy]) {
            return \sprintf('La copie n° %d de « %s » a %d page%s : choisissez une page entre 1 et %3$d.', $copy, $exam->getTitle(), $pages[$copy], $pages[$copy] > 1 ? 's' : '');
        }

        $file = $this->storage->newExamFile($exam, \sprintf('%s, page %d', $deposit->getOriginalName(), $filePage));
        $file->force($copy, $page);
        try {
            $this->reader->split([['file' => $this->storage->depositPath($deposit), 'page' => $filePage]], $this->storage->path($file));
        } catch (ScanReaderException $e) {
            (new Filesystem())->remove($this->storage->path($file));

            return 'La page n\'a pas pu être envoyée à son épreuve. '.$e->getMessage();
        }

        $this->storage->removeThumb($deposit, $deposit->page($filePage)['thumb'] ?? null);
        $deposit->attachPage($filePage, (int) $exam->getId(), $copy, $page);
        $this->entityManager->persist($file);
        $this->entityManager->flush();
        $this->bus->dispatch(new ReadScanFile((int) $file->getId()));

        return null;
    }
}
