<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un élément du sujet, à sa place dans l'ordre : section, texte commun, question ou annexe.
 *
 * Héritage en une seule table : le sujet se lit d'une requête, dans l'ordre.
 * Le discriminant reprend les codes du modèle JSON (assets/vue/lib/subject.js).
 */
#[ORM\Entity]
#[ORM\Table(name: 'subject_item')]
#[ORM\Index(name: 'subject_item_order', columns: ['exam_id', 'position'])]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string', length: 3)]
#[ORM\DiscriminatorMap(['sec' => Section::class, 'grp' => SharedText::class, 'q' => Question::class, 'ann' => Appendix::class])]
abstract class SubjectItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Exam $exam = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExam(): ?Exam
    {
        return $this->exam;
    }

    public function setExam(?Exam $exam): static
    {
        $this->exam = $exam;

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
}
