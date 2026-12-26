<?php

declare(strict_types=1);

namespace App\Assistant\Tool;

use App\Assistant\ProposedQuestions;
use App\Assistant\ToolError;
use App\Entity\AssistantAccess;
use App\Entity\QuestionProposal;
use App\Exam\ExamLock;
use App\Repository\QuestionProposalRepository;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ProposeQuestions implements AssistantTool
{
    /** Propositions en attente par compte : au-delà, l'enseignant doit d'abord relire. */
    public const int MAX_PENDING = 20;
    private const int MAX_NOTE = 1000;
    private const int MAX_ERRORS = 20;

    public function __construct(
        private OwnExams $ownExams,
        private ProposedQuestions $questions,
        private ExamLock $lock,
        private QuestionProposalRepository $proposals,
        private EntityManagerInterface $entityManager,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function definition(): Tool
    {
        return new Tool(
            name: 'proposer_questions',
            title: 'Proposer des questions',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'epreuve' => OwnExams::PARAMETER,
                    'questions' => ['type' => 'array', 'minItems' => 1, 'maxItems' => ProposedQuestions::MAX_QUESTIONS, 'items' => ProposedQuestions::schema()],
                    'remarque' => ['type' => 'string', 'maxLength' => self::MAX_NOTE, 'description' => 'Mot court à l\'enseignant : source utilisée, points à relire de près.'],
                ],
                'required' => ['epreuve', 'questions'],
                'additionalProperties' => false,
            ],
            description: 'Propose des questions pour une épreuve. Elles n\'entrent pas dans le sujet : l\'enseignant les relit dans Tickly et choisit celles qu\'il ajoute. Donnez-lui l\'adresse de relecture renvoyée. Si une question est refusée, rien n\'est enregistré : corrigez-la et renvoyez toutes les questions.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
        );
    }

    public function run(AssistantAccess $access, array $arguments): array
    {
        $exam = $this->ownExams->find($access->getUser(), $arguments['epreuve'] ?? null);
        if ($this->lock->isLocked($exam)) {
            throw new ToolError('Les copies de cette épreuve sont générées : son sujet est verrouillé. L\'enseignant peut la dupliquer dans Tickly pour en faire une nouvelle version.');
        }
        if ($this->proposals->countOfOwner($access->getUser()) >= self::MAX_PENDING) {
            throw new ToolError(\sprintf('%d propositions attendent déjà d\'être relues. L\'enseignant doit d\'abord les ajouter ou les écarter dans Tickly.', self::MAX_PENDING));
        }

        ['items' => $items, 'errors' => $errors] = $this->questions->read($exam, \is_array($arguments['questions'] ?? null) ? $arguments['questions'] : []);
        if ([] !== $errors) {
            throw new ToolError("Rien n'est enregistré. À corriger :\n- ".implode("\n- ", \array_slice($errors, 0, self::MAX_ERRORS)).(\count($errors) > self::MAX_ERRORS ? \sprintf("\n(et %d autres)", \count($errors) - self::MAX_ERRORS) : ''));
        }

        $note = \is_string($arguments['remarque'] ?? null) ? trim($arguments['remarque']) : '';
        $proposal = new QuestionProposal($exam, $access->getClient()->getName(), $items, mb_substr($note, 0, self::MAX_NOTE));
        $this->entityManager->persist($proposal);
        $this->entityManager->flush();

        return [
            'questions_proposees' => $proposal->questionCount(),
            'adresse_de_relecture' => $this->urls->generate('app_proposal_show', ['slug' => $exam->getSlug(), 'id' => $proposal->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'suite' => 'Les questions ne sont pas encore dans le sujet : donnez cette adresse à l\'enseignant pour qu\'il les relise et les ajoute.',
        ];
    }
}
