<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StudentListRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une liste d'élèves d'un enseignant (une classe, un groupe de TD…), réutilisable d'une épreuve à l'autre.
 */
#[ORM\Entity(repositoryClass: StudentListRepository::class)]
#[ORM\Index(name: 'student_list_owner', columns: ['owner_id'])]
class StudentList
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Donnez un nom à la liste, par exemple Terminale, groupe 2.')]
    #[Assert\Length(max: 120, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private string $name = '';

    /** @var Collection<int, Student> */
    #[ORM\OneToMany(targetEntity: Student::class, mappedBy: 'list', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['lastName' => 'ASC', 'firstName' => 'ASC'])]
    private Collection $students;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $owner, string $name = '')
    {
        $this->owner = $owner;
        $this->name = trim($name);
        $this->students = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    /** @return Collection<int, Student> */
    public function getStudents(): Collection
    {
        return $this->students;
    }

    public function addStudent(string $lastName, string $firstName, ?string $number): Student
    {
        $student = new Student($this, $lastName, $firstName, $number);
        $this->students->add($student);

        return $student;
    }

    public function removeStudent(Student $student): static
    {
        $this->students->removeElement($student);

        return $this;
    }

    /** Remplace tous les élèves de la liste. */
    public function clearStudents(): static
    {
        $this->students->clear();

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
