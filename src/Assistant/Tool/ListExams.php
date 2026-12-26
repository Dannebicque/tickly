<?php

declare(strict_types=1);

namespace App\Assistant\Tool;

use App\Entity\AssistantAccess;
use App\Repository\ExamRepository;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;

final readonly class ListExams implements AssistantTool
{
    private const int MAX = 50;

    public function __construct(private ExamRepository $exams, private OwnExams $ownExams)
    {
    }

    public function definition(): Tool
    {
        return new Tool(
            name: 'lister_epreuves',
            title: 'Lister les épreuves',
            inputSchema: [
                'type' => 'object',
                'properties' => ['recherche' => ['type' => 'string', 'description' => 'Mots du titre, pour réduire la liste.']],
                'additionalProperties' => false,
            ],
            description: \sprintf('Liste les épreuves (QCM papier) de l\'enseignant, la plus récemment modifiée d\'abord, %d au plus. Une épreuve verrouillée a déjà ses copies imprimées : on ne peut plus lui proposer de questions.', self::MAX),
            annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        );
    }

    public function run(AssistantAccess $access, array $arguments): array
    {
        $exams = $this->exams->findByOwner($access->getUser());
        $search = \is_string($arguments['recherche'] ?? null) ? mb_strtolower(trim($arguments['recherche'])) : '';
        if ('' !== $search) {
            $exams = array_values(array_filter($exams, static fn ($exam): bool => str_contains(mb_strtolower($exam->getTitle()), $search)));
        }

        return [
            'total' => \count($exams),
            'epreuves' => array_map($this->ownExams->describe(...), \array_slice($exams, 0, self::MAX)),
        ];
    }
}
