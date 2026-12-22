<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\ExamStep;
use App\Exam\QuestionCounting;
use App\Repository\ExamRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une épreuve : son sujet (sections, textes communs, questions), sa mise en page et son barème.
 */
#[ORM\Entity(repositoryClass: ExamRepository::class)]
#[ORM\UniqueConstraint(name: 'exam_owner_slug', columns: ['owner_id', 'slug'])]
#[ORM\HasLifecycleCallbacks]
class Exam
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: "Indiquez un titre pour l'épreuve.")]
    #[Assert\Length(max: 150, maxMessage: 'Le titre ne doit pas dépasser {{ limit }} caractères.')]
    private string $title = '';

    /** Identifiant lisible dans l'adresse, unique pour un enseignant. */
    #[ORM\Column(length: 160)]
    private string $slug = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $examDate = null;

    /** Nombre d'étapes terminées, de 0 (brouillon) à 7 (terminée). */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $stepsDone = 0;

    /** @var Collection<int, SubjectItem> */
    #[ORM\OneToMany(targetEntity: SubjectItem::class, mappedBy: 'exam', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $items;

    #[ORM\Embedded(class: ExamSettings::class, columnPrefix: 'layout_')]
    #[Assert\Valid]
    private ExamSettings $settings;

    #[ORM\Embedded(class: Scoring::class, columnPrefix: 'scoring_')]
    #[Assert\Valid]
    private Scoring $scoring;

    /** Graine du mélange des copies : fixée à la première génération, elle rend chaque copie reproductible. */
    #[ORM\Column(nullable: true)]
    private ?int $shuffleSeed = null;

    /** Date de la dernière génération des copies ; null si jamais générées ou si le sujet a changé depuis. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $copiesGeneratedAt = null;

    /** Liste d'élèves qui ont passé l'épreuve, pour reconnaître les numéros cochés. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?StudentList $studentList = null;

    /**
     * Choix de l'enseignant à l'identification, pour la liste rattachée :
     * élève de chaque copie (null : copie écartée) et motif des absences.
     *
     * @var array{copies?: array<int|string, ?int>, absences?: array<int|string, string>}
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $identification = [];

    /**
     * Questions retirées des notes ou données à tous, par position dans le sujet (à partir de 0).
     * Hors du sujet : l'éditeur et les formats texte n'ont pas à les connaître.
     *
     * @var array<int|string, string>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $questionCountings = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $owner, string $title = '')
    {
        $this->owner = $owner;
        $this->title = trim($title);
        $this->items = new ArrayCollection();
        $this->settings = new ExamSettings();
        $this->scoring = new Scoring();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = trim($title);

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getExamDate(): ?\DateTimeImmutable
    {
        return $this->examDate;
    }

    public function setExamDate(?\DateTimeImmutable $examDate): static
    {
        $this->examDate = $examDate;

        return $this;
    }

    public function getStepsDone(): int
    {
        return $this->stepsDone;
    }

    public function setStepsDone(int $stepsDone): static
    {
        $this->stepsDone = max(0, $stepsDone);

        return $this;
    }

    /** Marque les étapes jusqu'à $step comme terminées (sans jamais revenir en arrière). */
    public function completeStep(ExamStep $step): static
    {
        $this->stepsDone = max($this->stepsDone, $step->number());

        return $this;
    }

    public function isFinished(): bool
    {
        return $this->stepsDone >= ExamStep::count();
    }

    /** L'étape en cours, ou la dernière si l'épreuve est terminée. */
    public function currentStep(): ExamStep
    {
        return ExamStep::cases()[min($this->stepsDone, ExamStep::count() - 1)];
    }

    /** @return 'done'|'next'|'todo' */
    public function stepState(ExamStep $step): string
    {
        return match (true) {
            $step->index() < $this->stepsDone => 'done',
            $step->index() === $this->stepsDone => 'next',
            default => 'todo',
        };
    }

    public function isDone(ExamStep $step): bool
    {
        return $step->index() < $this->stepsDone;
    }

    /** @return Collection<int, SubjectItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /** Ajoute un élément à la fin du sujet. */
    public function addItem(SubjectItem $item): static
    {
        if (!$this->items->contains($item)) {
            $item->setExam($this);
            $item->setPosition($this->items->count());
            $this->items->add($item);
        }

        return $this;
    }

    public function removeItem(SubjectItem $item): static
    {
        $this->items->removeElement($item);

        return $this;
    }

    /** Vide le sujet (avant de le remplacer en entier, comme le fait l'éditeur). */
    public function clearItems(): static
    {
        $this->items->clear();

        return $this;
    }

    /** @return list<Question> */
    public function getQuestions(): array
    {
        return array_values(array_filter($this->items->toArray(), static fn (SubjectItem $item): bool => $item instanceof Question));
    }

    public function getTotalPoints(): float
    {
        return (float) array_sum(array_map(static fn (Question $q): float => $q->getPoints(), $this->getQuestions()));
    }

    /** Reprend la mise en page et le barème d'une autre épreuve (copie indépendante). */
    public function copySettingsFrom(self $source): static
    {
        $this->settings = clone $source->settings;
        $this->scoring = clone $source->scoring;

        return $this;
    }

    public function getSettings(): ExamSettings
    {
        return $this->settings;
    }

    public function getScoring(): Scoring
    {
        return $this->scoring;
    }

    /** La graine du mélange, tirée au hasard la première fois puis conservée. */
    public function getShuffleSeed(): int
    {
        return $this->shuffleSeed ??= random_int(1, 2_147_483_647);
    }

    public function setShuffleSeed(?int $seed): static
    {
        $this->shuffleSeed = $seed;

        return $this;
    }

    public function getCopiesGeneratedAt(): ?\DateTimeImmutable
    {
        return $this->copiesGeneratedAt;
    }

    public function markCopiesGenerated(): static
    {
        $this->getShuffleSeed();
        $this->copiesGeneratedAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * Le sujet ou la mise en page a changé : les copies déjà générées ne correspondent plus.
     * La graine est gardée, pour que l'ordre des questions inchangées reste le même.
     *
     * @return bool true si des copies générées viennent d'être déclarées obsolètes
     */
    public function markCopiesOutdated(): bool
    {
        $wasGenerated = null !== $this->copiesGeneratedAt;
        $this->copiesGeneratedAt = null;

        return $wasGenerated;
    }

    public function getStudentList(): ?StudentList
    {
        return $this->studentList;
    }

    public function setStudentList(?StudentList $studentList): static
    {
        // Les choix faits pour une autre liste ne valent plus
        if ($studentList !== $this->studentList) {
            $this->identification = [];
        }
        $this->studentList = $studentList;

        return $this;
    }

    /** @return array<int, ?int> élève choisi par l'enseignant (null : copie écartée), par numéro de copie */
    public function getCopyAssignments(): array
    {
        $assignments = [];
        foreach ($this->identification['copies'] ?? [] as $copy => $student) {
            $assignments[(int) $copy] = $student;
        }

        return $assignments;
    }

    /** Choisit l'élève d'une copie, ou l'écarte avec null. */
    public function assignCopy(int $copy, ?int $studentId): static
    {
        $this->identification['copies'][$copy] = $studentId;

        return $this;
    }

    /** Rend la copie au rapprochement par le numéro lu. */
    public function unassignCopy(int $copy): static
    {
        unset($this->identification['copies'][$copy]);

        return $this;
    }

    /** @return array<int, string> motif d'absence (absent, excused), par identifiant d'élève */
    public function getAbsences(): array
    {
        $absences = [];
        foreach ($this->identification['absences'] ?? [] as $student => $reason) {
            $absences[(int) $student] = $reason;
        }

        return $absences;
    }

    public function setAbsence(int $studentId, string $reason): static
    {
        $this->identification['absences'][$studentId] = $reason;

        return $this;
    }

    /** @return array<int, QuestionCounting> questions qui ne comptent pas normalement, par position dans le sujet */
    public function getQuestionCountings(): array
    {
        $countings = [];
        foreach ($this->questionCountings as $index => $value) {
            $countings[(int) $index] = QuestionCounting::from($value);
        }

        return $countings;
    }

    /** @param array<int, QuestionCounting> $countings */
    public function setQuestionCountings(array $countings): static
    {
        $this->questionCountings = array_map(
            static fn (QuestionCounting $c): string => $c->value,
            array_filter($countings, static fn (QuestionCounting $c): bool => QuestionCounting::Counted !== $c),
        );

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
