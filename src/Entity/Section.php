<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Section titrée du sujet (« Partie A : … »). */
#[ORM\Entity]
class Section extends SubjectItem
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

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
}
