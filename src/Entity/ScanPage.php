<?php

declare(strict_types=1);

namespace App\Entity;

use App\Scan\ScanPageStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une page lue dans un fichier de scans : la copie et la page reconnues par le QR code,
 * l'état de chaque case et ce que l'enseignant doit vérifier.
 */
#[ORM\Entity]
#[ORM\Index(name: 'scan_page_copy', columns: ['copy_number', 'page'])]
class ScanPage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'pages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ScanFile $file;

    /** Rang de la page dans le fichier déposé, à partir de 1. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $filePage;

    #[ORM\Column(length: 16, enumType: ScanPageStatus::class)]
    private ScanPageStatus $status;

    #[ORM\Column(nullable: true)]
    private ?int $copyNumber = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $page = null;

    /** Assurance de la lecture, de 0 à 1 (la case la moins sûre de la page). */
    #[ORM\Column(nullable: true)]
    private ?float $confidence = null;

    /** Numéro d'élève coché sur la page, s'il est complet et sans ambiguïté. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $studentNumber = null;

    /** @var list<array<string, mixed>> état de chaque case (kind, question, answer, fill, state…) */
    #[ORM\Column(type: Types::JSON)]
    private array $boxes = [];

    /** @var list<array<string, mixed>> ce que l'enseignant doit trancher (reason, kind, question…) */
    #[ORM\Column(type: Types::JSON)]
    private array $review = [];

    /** Nom de l'image de la page redressée, gardée si elle a des points à vérifier (ScanStorage::imagePath). */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $image = null;

    /**
     * Décisions de l'enseignant à l'écran de vérification, par point (App\Scan\ReviewCases) :
     * « box:3 » => cochée ou non, « q:5 » => réponse gardée ou null, « id » => numéro d'élève.
     *
     * @var array<string, bool|int|string|null>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $decisions = [];

    public function __construct(ScanFile $file, int $filePage, ScanPageStatus $status)
    {
        $this->file = $file;
        $this->filePage = $filePage;
        $this->status = $status;
    }

    /**
     * Page construite à partir d'une entrée de la réponse du lecteur (tickly_scanner).
     *
     * @param array<string, mixed> $result
     */
    public static function fromReading(ScanFile $file, array $result): self
    {
        $page = new self(
            $file,
            \is_int($result['filePage'] ?? null) ? $result['filePage'] : 0,
            ScanPageStatus::tryFrom(\is_string($result['status'] ?? null) ? $result['status'] : '') ?? ScanPageStatus::Unidentified,
        );
        $page->copyNumber = \is_int($result['copy'] ?? null) ? $result['copy'] : null;
        $page->page = \is_int($result['page'] ?? null) ? $result['page'] : null;
        $page->confidence = is_numeric($result['confidence'] ?? null) ? (float) $result['confidence'] : null;
        $page->studentNumber = \is_string($result['studentNumber'] ?? null) ? $result['studentNumber'] : null;
        $page->boxes = self::listOfArrays($result['boxes'] ?? []);
        $page->review = self::listOfArrays($result['review'] ?? []);
        $page->image = \is_string($result['image'] ?? null) ? mb_substr($result['image'], 0, 40) : null;

        return $page;
    }

    /** @return list<array<string, mixed>> */
    private static function listOfArrays(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFile(): ScanFile
    {
        return $this->file;
    }

    public function getFilePage(): int
    {
        return $this->filePage;
    }

    public function getStatus(): ScanPageStatus
    {
        return $this->status;
    }

    public function getCopyNumber(): ?int
    {
        return $this->copyNumber;
    }

    public function getPage(): ?int
    {
        return $this->page;
    }

    public function getConfidence(): ?float
    {
        return $this->confidence;
    }

    public function getStudentNumber(): ?string
    {
        return $this->studentNumber;
    }

    /** @return list<array<string, mixed>> */
    public function getBoxes(): array
    {
        return $this->boxes;
    }

    /** @return list<array<string, mixed>> */
    public function getReview(): array
    {
        return $this->review;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    /** L'image a été effacée (conservation des scans) : les résultats de lecture restent. */
    public function forgetImage(): void
    {
        $this->image = null;
    }

    /** @return array<string, bool|int|string|null> */
    public function getDecisions(): array
    {
        return $this->decisions;
    }

    public function hasDecision(string $key): bool
    {
        return \array_key_exists($key, $this->decisions);
    }

    public function decide(string $key, bool|int|string|null $value): void
    {
        $this->decisions[$key] = $value;
    }
}
