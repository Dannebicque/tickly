<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Une réponse proposée à une question, juste ou non. */
#[ORM\Entity]
class Answer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'answers')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Question $question = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    #[ORM\Column(type: Types::TEXT)]
    private string $text;

    #[ORM\Column]
    private bool $correct;

    /** Barème propre à la réponse : « points=1 » (réponse unique), « juste=1, faux=-1 » (plusieurs réponses). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $scoring = null;

    public function __construct(string $text = '', bool $correct = false)
    {
        $this->text = $text;
        $this->correct = $correct;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuestion(): ?Question
    {
        return $this->question;
    }

    public function setQuestion(?Question $question): static
    {
        $this->question = $question;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function setText(string $text): static
    {
        $this->text = $text;

        return $this;
    }

    public function isCorrect(): bool
    {
        return $this->correct;
    }

    public function setCorrect(bool $correct): static
    {
        $this->correct = $correct;

        return $this;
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
}
