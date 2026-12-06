<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ScanFileRepository;
use App\Scan\ScanFileStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un fichier déposé à l'étape Scans (PDF du copieur ou photo) et l'état de sa lecture.
 *
 * Le fichier lui-même est rangé par App\Scan\ScanStorage ; les pages lues sont dans ScanPage.
 */
#[ORM\Entity(repositoryClass: ScanFileRepository::class)]
#[ORM\Index(name: 'scan_file_exam', columns: ['exam_id'])]
class ScanFile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Exam $exam;

    /** Nom du fichier chez l'enseignant, pour l'affichage seulement. */
    #[ORM\Column(length: 255)]
    private string $originalName;

    /** Nom du fichier rangé sur le serveur (aléatoire, avec son extension). */
    #[ORM\Column(length: 80)]
    private string $storedName;

    #[ORM\Column(length: 12, enumType: ScanFileStatus::class)]
    private ScanFileStatus $status = ScanFileStatus::Queued;

    /** Explication affichée si la lecture a échoué. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    #[ORM\Column]
    private \DateTimeImmutable $uploadedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    /** Avertissement envoyé avant l'effacement du fichier (App\Retention\ScanRetention). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $retentionWarnedAt = null;

    /** Fichier et images effacés au bout de la durée de conservation ; les pages lues restent. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $erasedAt = null;

    /** Page rattachée à la main depuis le dépôt de l'accueil (QR code illisible) : sa copie et sa page. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $forcedCopy = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $forcedPage = null;

    /** @var Collection<int, ScanPage> */
    #[ORM\OneToMany(targetEntity: ScanPage::class, mappedBy: 'file', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['filePage' => 'ASC'])]
    private Collection $pages;

    public function __construct(Exam $exam, string $originalName, string $storedName)
    {
        $this->exam = $exam;
        $this->originalName = mb_substr($originalName, 0, 255);
        $this->storedName = $storedName;
        $this->uploadedAt = new \DateTimeImmutable();
        $this->pages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExam(): Exam
    {
        return $this->exam;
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

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function getRetentionWarnedAt(): ?\DateTimeImmutable
    {
        return $this->retentionWarnedAt;
    }

    public function markRetentionWarned(\DateTimeImmutable $at): void
    {
        $this->retentionWarnedAt = $at;
    }

    public function getErasedAt(): ?\DateTimeImmutable
    {
        return $this->erasedAt;
    }

    public function isErased(): bool
    {
        return null !== $this->erasedAt;
    }

    /** Le fichier et les images des pages sont effacés du disque : les résultats de lecture restent. */
    public function markErased(\DateTimeImmutable $at): void
    {
        $this->erasedAt = $at;
        foreach ($this->pages as $page) {
            $page->forgetImage();
        }
    }

    /** @return array{copy: int, page: int}|null */
    public function getForced(): ?array
    {
        return null !== $this->forcedCopy && null !== $this->forcedPage ? ['copy' => $this->forcedCopy, 'page' => $this->forcedPage] : null;
    }

    /** Toutes les pages du fichier sont lues comme cette page de cette copie, sans leur QR code. */
    public function force(int $copy, int $page): void
    {
        $this->forcedCopy = $copy;
        $this->forcedPage = $page;
    }

    /** @return Collection<int, ScanPage> */
    public function getPages(): Collection
    {
        return $this->pages;
    }

    public function startReading(): void
    {
        $this->status = ScanFileStatus::Reading;
        $this->error = null;
        $this->pages->clear();
    }

    /** À lire (à nouveau) ; $error explique pourquoi la lecture précédente n'a pas abouti. */
    public function requeue(?string $error = null): void
    {
        $this->status = ScanFileStatus::Queued;
        $this->error = $error;
        $this->readAt = null;
        $this->pages->clear();
    }

    public function addPage(ScanPage $page): void
    {
        $this->pages->add($page);
    }

    public function markRead(): void
    {
        $this->status = ScanFileStatus::Done;
        $this->readAt = new \DateTimeImmutable();
    }

    public function markFailed(string $error): void
    {
        $this->status = ScanFileStatus::Failed;
        $this->error = $error;
        $this->readAt = new \DateTimeImmutable();
        $this->pages->clear();
    }
}
