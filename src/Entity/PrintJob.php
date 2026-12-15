<?php

declare(strict_types=1);

namespace App\Entity;

use App\Print\PrintJobKind;
use App\Print\PrintJobStatus;
use App\Repository\PrintJobRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Préparation d'un PDF d'impression (copies ou corrigé) en tâche de fond : une seule par épreuve et par document.
 * Elle disparaît quand le PDF est prêt ; un échec reste affiché jusqu'au nouvel essai.
 */
#[ORM\Entity(repositoryClass: PrintJobRepository::class)]
#[ORM\UniqueConstraint(name: 'print_job_exam_kind', columns: ['exam_id', 'kind'])]
class PrintJob
{
    /** Au-delà, une préparation en attente n'a sans doute pas été prise par le worker. */
    public const string STALLED_QUEUED = '-2 minutes';
    /** Au-delà, une préparation en cours a sans doute été interrompue (worker arrêté). */
    public const string STALLED_RUNNING = '-30 minutes';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Exam $exam;

    #[ORM\Column(length: 16, enumType: PrintJobKind::class)]
    private PrintJobKind $kind;

    #[ORM\Column(length: 16, enumType: PrintJobStatus::class)]
    private PrintJobStatus $status = PrintJobStatus::Queued;

    /** Nombre de copies demandé : appliqué à l'épreuve seulement quand les copies sont prêtes. */
    #[ORM\Column(nullable: true)]
    private ?int $copies = null;

    /** Explication pour l'enseignant, si la préparation a échoué. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Exam $exam, PrintJobKind $kind)
    {
        $this->exam = $exam;
        $this->kind = $kind;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExam(): Exam
    {
        return $this->exam;
    }

    public function getKind(): PrintJobKind
    {
        return $this->kind;
    }

    public function getStatus(): PrintJobStatus
    {
        return $this->status;
    }

    public function getCopies(): ?int
    {
        return $this->copies;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** Nouvelle demande : en attente du worker. */
    public function queue(?int $copies = null): void
    {
        $this->status = PrintJobStatus::Queued;
        $this->copies = $copies;
        $this->error = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function start(): void
    {
        $this->status = PrintJobStatus::Running;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function fail(string $error): void
    {
        $this->status = PrintJobStatus::Failed;
        $this->error = $error;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** En attente ou en cours, et pas abandonnée par un worker arrêté. */
    public function isActive(): bool
    {
        return match ($this->status) {
            PrintJobStatus::Queued, PrintJobStatus::Running => !$this->isStalled(),
            PrintJobStatus::Failed => false,
        };
    }

    /** Rien ne bouge depuis longtemps : le worker est peut-être arrêté, l'enseignant peut relancer. */
    public function isStalled(): bool
    {
        return match ($this->status) {
            PrintJobStatus::Queued => $this->updatedAt < new \DateTimeImmutable(self::STALLED_QUEUED),
            PrintJobStatus::Running => $this->updatedAt < new \DateTimeImmutable(self::STALLED_RUNNING),
            PrintJobStatus::Failed => false,
        };
    }
}
