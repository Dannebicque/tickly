<?php

declare(strict_types=1);

namespace App\Assistant\Tool;

use App\Entity\AssistantAccess;
use App\Exam\SubjectMapper;
use App\Format\TicklyText;
use App\Repository\QuestionProposalRepository;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;

final readonly class ReadSubject implements AssistantTool
{
    public function __construct(
        private OwnExams $ownExams,
        private SubjectMapper $subjectMapper,
        private TicklyText $text,
        private QuestionProposalRepository $proposals,
    ) {
    }

    public function definition(): Tool
    {
        return new Tool(
            name: 'lire_sujet',
            title: 'Lire un sujet',
            inputSchema: [
                'type' => 'object',
                'properties' => ['epreuve' => OwnExams::PARAMETER],
                'required' => ['epreuve'],
                'additionalProperties' => false,
            ],
            description: 'Lit le sujet d\'une épreuve avec son corrigé, au format texte de Tickly : « # » ouvre une question, « + » une réponse juste, « - » une réponse fausse, « ## » une partie, « >>> » un texte commun. Donne aussi les questions déjà proposées et pas encore relues. À lire avant de proposer des questions, pour ne pas répéter celles qui existent.',
            annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        );
    }

    public function run(AssistantAccess $access, array $arguments): array
    {
        $exam = $this->ownExams->find($access->getUser(), $arguments['epreuve'] ?? null);
        $pending = array_merge(...array_map(static fn ($proposal): array => $proposal->getItems(), $this->proposals->ofExam($exam)));

        return $this->ownExams->describe($exam) + [
            'sujet' => $this->text->serialize($this->subjectMapper->toArray($exam)),
            'propositions_a_relire' => $this->text->serialize($pending),
        ];
    }
}
