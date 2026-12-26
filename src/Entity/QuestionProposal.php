<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\QuestionProposalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Des questions proposées par un assistant IA pour une épreuve. Elles n'entrent dans le sujet
 * que si l'enseignant les ajoute, après les avoir relues ; la proposition est alors effacée.
 */
#[ORM\Entity(repositoryClass: QuestionProposalRepository::class)]
class QuestionProposal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @param list<array<string, mixed>> $items éléments au modèle JSON de l'éditeur (App\Exam\SubjectMapper) */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Exam $exam,
        /** Nom que l'assistant a déclaré : la proposition reste lisible après le retrait de son accès. */
        #[ORM\Column(length: 100)]
        private string $assistant,
        #[ORM\Column(type: Types::JSON)]
        private array $items,
        /** Mot de l'assistant à l'enseignant (sources, points à relire). */
        #[ORM\Column(type: Types::TEXT)]
        private string $note = '',
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExam(): Exam
    {
        return $this->exam;
    }

    public function getAssistant(): string
    {
        return $this->assistant;
    }

    /** @return list<array<string, mixed>> */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getNote(): string
    {
        return $this->note;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function questionCount(): int
    {
        return \count(array_filter($this->items, static fn (array $item): bool => 'q' === ($item['k'] ?? null)));
    }

    /**
     * Les questions gardées par l'enseignant, avec leur section et leur texte commun
     * (retirés s'il n'en reste aucune question).
     *
     * @param list<int> $kept positions des questions gardées dans $items (à partir de 0)
     *
     * @return list<array<string, mixed>>
     */
    public function keep(array $kept): array
    {
        $result = [];
        $section = $shared = null;
        foreach ($this->items as $i => $item) {
            $kind = $item['k'] ?? null;
            if ('sec' === $kind) {
                [$section, $shared] = [$item, null];
            } elseif ('grp' === $kind) {
                $shared = $item;
            } elseif (\in_array($i, $kept, true)) {
                foreach ([$section, true === ($item['g'] ?? false) ? $shared : null] as $before) {
                    if (null !== $before) {
                        $result[] = $before;
                    }
                }
                $result[] = $item;
                $section = $shared = null;
            }
        }

        return $result;
    }
}
