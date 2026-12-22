<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GradingVersionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Barème remplacé depuis l'écran « Ajuster le barème », gardé pour pouvoir y revenir.
 * Aucune note d'élève : seulement les réglages et la moyenne qu'ils donnaient.
 */
#[ORM\Entity(repositoryClass: GradingVersionRepository::class)]
#[ORM\Index(name: 'grading_version_exam', columns: ['exam_id'])]
class GradingVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Exam $exam;

    #[ORM\Column]
    private \DateTimeImmutable $replacedAt;

    /**
     * @param array<string, mixed> $settings GradingSettings::toArray
     * @param string               $subject  empreinte du sujet imprimé auquel ces réglages s'appliquent
     */
    public function __construct(
        Exam $exam,
        #[ORM\Column(type: Types::JSON)]
        private array $settings,
        #[ORM\Column(length: 40)]
        private string $subject,
        #[ORM\Column(nullable: true)]
        private ?float $mean = null,
        #[ORM\Column(nullable: true)]
        private ?float $scale = null,
    ) {
        $this->exam = $exam;
        $this->replacedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExam(): Exam
    {
        return $this->exam;
    }

    /** @return array<string, mixed> */
    public function getSettings(): array
    {
        return $this->settings;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getMean(): ?float
    {
        return $this->mean;
    }

    public function getScale(): ?float
    {
        return $this->scale;
    }

    public function getReplacedAt(): \DateTimeImmutable
    {
        return $this->replacedAt;
    }
}
