<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Un élève d'une liste. Le numéro est celui que l'élève coche sur sa copie ; il peut manquer.
 */
#[ORM\Entity]
#[ORM\Index(name: 'student_by_list', columns: ['list_id'])]
class Student
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'students')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private StudentList $list;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $number;

    #[ORM\Column(length: 100)]
    private string $lastName;

    #[ORM\Column(length: 100)]
    private string $firstName;

    public function __construct(StudentList $list, string $lastName, string $firstName, ?string $number)
    {
        $this->list = $list;
        $this->lastName = $lastName;
        $this->firstName = $firstName;
        $this->number = '' === $number ? null : $number;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getList(): StudentList
    {
        return $this->list;
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function update(string $lastName, string $firstName, ?string $number): void
    {
        $this->lastName = $lastName;
        $this->firstName = $firstName;
        $this->number = '' === $number ? null : $number;
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }
}
