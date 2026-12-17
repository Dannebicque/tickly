<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Section titrée du sujet (« Partie A : … »). */
#[ORM\Entity]
class Section extends SubjectItem
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

    /** Barème détaillé des questions à réponse unique de la section (« juste=2, faux=-1 »), en plus de celui de l'épreuve. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $scoringSingle = null;

    /** Barème détaillé des questions à plusieurs réponses de la section. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $scoringMultiple = null;

    /** Consigne imprimée sous le titre, avant les questions (« Une seule bonne réponse par question… »). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $intro = null;

    /** Questions de la section imprimées dans l'ordre du sujet, même si l'épreuve mélange les questions. */
    #[ORM\Column(nullable: true)]
    private ?bool $questionsInOrder = null;

    public function __construct(string $title = '')
    {
        $this->title = $title;
    }

    public function getTitle(): string
    {
        return (string) $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getIntro(): string
    {
        return (string) $this->intro;
    }

    public function setIntro(string $intro): static
    {
        $this->intro = '' === trim($intro) ? null : $intro;

        return $this;
    }

    public function getScoringSingle(): string
    {
        return (string) $this->scoringSingle;
    }

    public function getScoringMultiple(): string
    {
        return (string) $this->scoringMultiple;
    }

    public function setScoring(string $single, string $multiple): static
    {
        $this->scoringSingle = '' === trim($single) ? null : trim($single);
        $this->scoringMultiple = '' === trim($multiple) ? null : trim($multiple);

        return $this;
    }

    public function hasQuestionsInOrder(): bool
    {
        return true === $this->questionsInOrder;
    }

    public function setQuestionsInOrder(bool $inOrder): static
    {
        $this->questionsInOrder = $inOrder ?: null;

        return $this;
    }
}
