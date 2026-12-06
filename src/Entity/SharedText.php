<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Texte commun à plusieurs questions (document, énoncé d'exercice).
 * Les questions qui le suivent avec « rattachée » à vrai en dépendent ;
 * au mélange, le texte et ses questions restent d'un bloc.
 */
#[ORM\Entity]
class SharedText extends SubjectItem
{
    // Les colonnes sont nullables : la table est partagée avec les autres éléments.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $heading = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    public function __construct(string $heading = '', string $body = '')
    {
        $this->heading = $heading;
        $this->body = $body;
    }

    public function getHeading(): string
    {
        return (string) $this->heading;
    }

    public function setHeading(string $heading): static
    {
        $this->heading = $heading;

        return $this;
    }

    public function getBody(): string
    {
        return (string) $this->body;
    }

    public function setBody(string $body): static
    {
        $this->body = $body;

        return $this;
    }
}
