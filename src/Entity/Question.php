<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\QuestionType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une question : à une réponse, à plusieurs réponses, ou rédigée.
 */
#[ORM\Entity]
class Question extends SubjectItem
{
    // Colonnes nullables en base (table partagée avec les sections et textes communs),
    // toujours renseignées pour une question.
    #[ORM\Column(length: 1, nullable: true, enumType: QuestionType::class)]
    private QuestionType $type = QuestionType::Single;

    #[ORM\Column(nullable: true)]
    private float $points = 1.0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private string $statement = '';

    /** Rattachée au texte commun qui la précède. */
    #[ORM\Column(nullable: true)]
    private bool $grouped = false;

    /** Nombre de lignes laissées pour une réponse rédigée. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $lines = null;

    /** Hauteur d'une ligne de réponse rédigée, en millimètres ; null : valeur par défaut (App\Exam\AnswerLines). */
    #[ORM\Column(nullable: true)]
    private ?float $lineHeight = null;

    /** Lignes pointillées dans le cadre de réponse rédigée (dots d'AMC) ; false : cadre vide ; null : valeur par défaut. */
    #[ORM\Column(nullable: true)]
    private ?bool $dottedLines = null;

    /** Barème détaillé propre à la question (« juste=2, faux=-0.5 », « retrait=3 »…), qui l'emporte sur ceux de l'épreuve et de la section. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $scoring = null;

    /** Réponses imprimées dans l'ordre du sujet, même si l'épreuve mélange les réponses (échelle, « aucune de ces réponses »…). */
    #[ORM\Column(nullable: true)]
    private ?bool $answersInOrder = null;

    /** @var Collection<int, Answer> */
    #[ORM\OneToMany(targetEntity: Answer::class, mappedBy: 'question', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $answers;

    public function __construct(QuestionType $type = QuestionType::Single, string $statement = '', float $points = 1.0)
    {
        $this->type = $type;
        $this->statement = $statement;
        $this->points = $points;
        $this->answers = new ArrayCollection();
    }

    public function getType(): QuestionType
    {
        return $this->type;
    }

    public function setType(QuestionType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getPoints(): float
    {
        return $this->points;
    }

    public function setPoints(float $points): static
    {
        $this->points = $points;

        return $this;
    }

    public function getStatement(): string
    {
        return $this->statement;
    }

    public function setStatement(string $statement): static
    {
        $this->statement = $statement;

        return $this;
    }

    public function isGrouped(): bool
    {
        return $this->grouped;
    }

    public function setGrouped(bool $grouped): static
    {
        $this->grouped = $grouped;

        return $this;
    }

    public function getLines(): ?int
    {
        return $this->lines;
    }

    public function setLines(?int $lines): static
    {
        $this->lines = $lines;

        return $this;
    }

    public function getLineHeight(): ?float
    {
        return $this->lineHeight;
    }

    public function setLineHeight(?float $lineHeight): static
    {
        $this->lineHeight = $lineHeight;

        return $this;
    }

    public function getDottedLines(): ?bool
    {
        return $this->dottedLines;
    }

    public function setDottedLines(?bool $dottedLines): static
    {
        $this->dottedLines = $dottedLines;

        return $this;
    }

    /** @return Collection<int, Answer> */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addAnswer(Answer $answer): static
    {
        if (!$this->answers->contains($answer)) {
            $answer->setQuestion($this);
            $answer->setPosition($this->answers->count());
            $this->answers->add($answer);
        }

        return $this;
    }

    public function removeAnswer(Answer $answer): static
    {
        $this->answers->removeElement($answer);

        return $this;
    }

    public function hasCorrectAnswer(): bool
    {
        return $this->answers->exists(static fn (int $i, Answer $a): bool => $a->isCorrect());
    }

    public function getScoring(): string
    {
        return (string) $this->scoring;
    }

    public function setScoring(string $scoring): static
    {
        $this->scoring = '' === trim($scoring) ? null : trim($scoring);

        return $this;
    }

    public function hasAnswersInOrder(): bool
    {
        return true === $this->answersInOrder;
    }

    public function setAnswersInOrder(bool $inOrder): static
    {
        $this->answersInOrder = $inOrder ?: null;

        return $this;
    }
}
