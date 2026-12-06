<?php

declare(strict_types=1);

namespace App\Scan;

use App\Entity\ScanFile;
use App\Entity\ScanPage;

/**
 * Bilan des scans d'une épreuve, en copies et en cases (pas en « pages détectées »).
 */
final readonly class ScanSummary
{
    /**
     * @param int                                  $copiesReceived  copies dont au moins une page a été reconnue
     * @param int                                  $pagesRecognized pages rattachées à leur copie et lues
     * @param int                                  $pagesUnreadable pages dont le QR code ou les repères sont illisibles
     * @param int                                  $pagesForeign    pages d'une autre épreuve
     * @param int                                  $pagesBlank      pages blanches ou versos, ignorés
     * @param list<string>                         $duplicates      pages reçues plusieurs fois (« copie 12, page 2 »)
     * @param int                                  $boxesRead       cases lues sur les pages reconnues
     * @param int                                  $toReview        points à trancher à l'écran de vérification
     * @param int                                  $pending         fichiers en attente ou en cours de lecture
     * @param list<array{file: string, page: int}> $unreadable      pages à scanner à nouveau
     */
    public function __construct(
        public int $copiesReceived = 0,
        public int $pagesRecognized = 0,
        public int $pagesUnreadable = 0,
        public int $pagesForeign = 0,
        public int $pagesBlank = 0,
        public array $duplicates = [],
        public int $boxesRead = 0,
        public int $toReview = 0,
        public int $pending = 0,
        public array $unreadable = [],
    ) {
    }

    /** @param list<ScanFile> $files */
    public static function of(array $files): self
    {
        $copies = [];
        $seen = [];
        $counts = ['ok' => 0, 'unreadable' => 0, 'foreign' => 0, 'blank' => 0, 'boxes' => 0, 'review' => 0];
        $unreadable = [];
        foreach ($files as $file) {
            foreach ($file->getPages() as $page) {
                if (ScanPageStatus::Ok === $page->getStatus()) {
                    self::recognized($page, $counts, $copies, $seen);
                    continue;
                }
                $kind = match ($page->getStatus()) {
                    ScanPageStatus::Foreign => 'foreign',
                    ScanPageStatus::Blank => 'blank',
                    default => 'unreadable',
                };
                ++$counts[$kind];
                if ('unreadable' === $kind) {
                    $unreadable[] = ['file' => $file->getOriginalName(), 'page' => $page->getFilePage()];
                }
            }
        }
        $duplicates = array_keys(array_filter($seen, static fn (int $n): bool => $n > 1));

        return new self(
            copiesReceived: \count($copies),
            pagesRecognized: $counts['ok'],
            pagesUnreadable: $counts['unreadable'],
            pagesForeign: $counts['foreign'],
            pagesBlank: $counts['blank'],
            duplicates: array_map('strval', $duplicates),
            boxesRead: $counts['boxes'],
            toReview: $counts['review'],
            pending: \count(array_filter($files, static fn (ScanFile $f): bool => $f->getStatus()->isPending())),
            unreadable: $unreadable,
        );
    }

    /**
     * @param array<string, int> $counts
     * @param array<int, true>   $copies
     * @param array<string, int> $seen
     */
    private static function recognized(ScanPage $page, array &$counts, array &$copies, array &$seen): void
    {
        ++$counts['ok'];
        $counts['boxes'] += \count($page->getBoxes());
        // Un numéro d'élève incomplet compte pour un seul point, pas un par chiffre
        $review = $page->getReview();
        $identity = array_filter($review, static fn (array $item): bool => 'id' === ($item['kind'] ?? null));
        $counts['review'] += \count($review) - \count($identity) + ([] === $identity ? 0 : 1);
        $copies[(int) $page->getCopyNumber()] = true;
        $key = \sprintf('copie %d, page %d', (int) $page->getCopyNumber(), (int) $page->getPage());
        $seen[$key] = ($seen[$key] ?? 0) + 1;
    }

    public function hasResults(): bool
    {
        return $this->pagesRecognized + $this->pagesUnreadable + $this->pagesForeign + $this->pagesBlank > 0;
    }
}
