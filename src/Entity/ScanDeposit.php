<?php

declare(strict_types=1);

namespace App\Entity;

use App\Deposit\DepositPageState;
use App\Deposit\PendingReason;
use App\Repository\ScanDepositRepository;
use App\Scan\ScanFileStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un fichier déposé depuis l'accueil, toutes épreuves confondues.
 *
 * Le tri (App\Deposit\SortScanDepositHandler) envoie chaque page reconnue à son épreuve, dans
 * un nouveau fichier de scans (ScanFile) lu comme un dépôt ordinaire. Les autres pages restent
 * ici, « à rattacher à la main ».
 *
 * @phpstan-type DepositPage array{filePage: int, state: string, reason: string|null, exam: int|null, copy: int|null, page: int|null, thumb: string|null}
 */
#[ORM\Entity(repositoryClass: ScanDepositRepository::class)]
#[ORM\Index(name: 'scan_deposit_owner', columns: ['owner_id'])]
class ScanDeposit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    /** Nom du fichier chez l'enseignant, pour l'affichage seulement. */
    #[ORM\Column(length: 255)]
    private string $originalName;

    /** Nom du fichier rangé sur le serveur (aléatoire, avec son extension). */
    #[ORM\Column(length: 80)]
    private string $storedName;

    #[ORM\Column(length: 12, enumType: ScanFileStatus::class)]
    private ScanFileStatus $status = ScanFileStatus::Queued;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    #[ORM\Column]
    private \DateTimeImmutable $uploadedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sortedAt = null;

    /** Avertissement envoyé avant l'effacement du dépôt (App\Retention\ScanRetention). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $retentionWarnedAt = null;

    /** @var list<DepositPage> */
    #[ORM\Column(type: Types::JSON)]
    private array $pages = [];

    public function __construct(User $owner, string $originalName, string $storedName)
    {
        $this->owner = $owner;
        $this->originalName = mb_substr($originalName, 0, 255);
        $this->storedName = $storedName;
        $this->uploadedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getStoredName(): string
    {
        return $this->storedName;
    }

    public function getStatus(): ScanFileStatus
    {
        return $this->status;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getUploadedAt(): \DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function getSortedAt(): ?\DateTimeImmutable
    {
        return $this->sortedAt;
    }

    public function getRetentionWarnedAt(): ?\DateTimeImmutable
    {
        return $this->retentionWarnedAt;
    }

    public function markRetentionWarned(\DateTimeImmutable $at): void
    {
        $this->retentionWarnedAt = $at;
    }

    /** @return list<DepositPage> */
    public function getPages(): array
    {
        return $this->pages;
    }

    /** @return list<DepositPage> */
    public function pagesIn(DepositPageState $state): array
    {
        return array_values(array_filter($this->pages, static fn (array $p): bool => $state->value === $p['state']));
    }

    /** @return DepositPage|null */
    public function page(int $filePage): ?array
    {
        foreach ($this->pages as $page) {
            if ($filePage === $page['filePage']) {
                return $page;
            }
        }

        return null;
    }

    /** @return array<string, int> état (DepositPageState) => nombre de pages */
    public function stateCounts(): array
    {
        return array_count_values(array_column($this->pages, 'state'));
    }

    /**
     * Pages rattachées, par épreuve.
     *
     * @return array<int, int> identifiant de l'épreuve => nombre de pages
     */
    public function attachedCounts(): array
    {
        $counts = [];
        foreach ($this->pagesIn(DepositPageState::Attached) as $page) {
            $counts[(int) $page['exam']] = ($counts[(int) $page['exam']] ?? 0) + 1;
        }

        return $counts;
    }

    public function startSorting(): void
    {
        $this->status = ScanFileStatus::Reading;
        $this->error = null;
    }

    /** À trier (à nouveau) ; $error explique pourquoi le tri précédent n'a pas abouti. */
    public function requeue(?string $error = null): void
    {
        $this->status = ScanFileStatus::Queued;
        $this->error = $error;
    }

    public function markFailed(string $error): void
    {
        $this->status = ScanFileStatus::Failed;
        $this->error = $error;
        $this->sortedAt = new \DateTimeImmutable();
    }

    /** @param list<DepositPage> $pages */
    public function markSorted(array $pages): void
    {
        $this->pages = $pages;
        $this->status = ScanFileStatus::Done;
        $this->sortedAt = new \DateTimeImmutable();
    }

    public function attachPage(int $filePage, int $examId, int $copy, int $page): void
    {
        $this->updatePage($filePage, ['state' => DepositPageState::Attached->value, 'exam' => $examId, 'copy' => $copy, 'page' => $page, 'thumb' => null]);
    }

    public function dismissPage(int $filePage): void
    {
        $this->updatePage($filePage, ['state' => DepositPageState::Dismissed->value, 'thumb' => null]);
    }

    /**
     * @return DepositPage
     */
    public static function newPage(int $filePage, DepositPageState $state, ?PendingReason $reason = null, ?int $exam = null, ?int $copy = null, ?int $page = null, ?string $thumb = null): array
    {
        return ['filePage' => $filePage, 'state' => $state->value, 'reason' => $reason?->value, 'exam' => $exam, 'copy' => $copy, 'page' => $page, 'thumb' => $thumb];
    }

    /** @param array<string, mixed> $changes */
    private function updatePage(int $filePage, array $changes): void
    {
        $pages = $this->pages;
        foreach ($pages as $i => $page) {
            if ($filePage === $page['filePage']) {
                /** @var DepositPage $updated */
                $updated = [...$page, ...$changes];
                $pages[$i] = $updated;
            }
        }
        $this->pages = $pages;
    }
}
