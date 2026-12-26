<?php

declare(strict_types=1);

namespace App\Assistant\Tool;

use App\Assistant\ToolError;
use App\Entity\AssistantAccess;
use App\Entity\Exam;
use App\Exam\ExamSlugger;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class CreateExam implements AssistantTool
{
    public function __construct(
        private OwnExams $ownExams,
        private ExamSlugger $slugger,
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
        private UsageRecorder $usage,
    ) {
    }

    public function definition(): Tool
    {
        return new Tool(
            name: 'creer_epreuve',
            title: 'Créer une épreuve vide',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'titre' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150, 'description' => 'Titre imprimé en haut de chaque copie. Exemple : Probabilités, contrôle 3.'],
                    'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Date de l\'épreuve (AAAA-MM-JJ), si l\'enseignant l\'a donnée.'],
                ],
                'required' => ['titre'],
                'additionalProperties' => false,
            ],
            description: 'Crée une épreuve sans question, à compléter avec proposer_questions. À utiliser seulement si l\'enseignant veut une nouvelle épreuve : sinon, choisissez-en une avec lister_epreuves.',
            annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
        );
    }

    public function run(AssistantAccess $access, array $arguments): array
    {
        $exam = new Exam($access->getUser(), \is_string($arguments['titre'] ?? null) ? $arguments['titre'] : '');
        if (\is_string($arguments['date'] ?? null)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $arguments['date']);
            if (false === $date || $date->format('Y-m-d') !== $arguments['date']) {
                throw new ToolError('Cette date n\'existe pas.');
            }
            $exam->setExamDate($date);
        }
        foreach ($this->validator->validate($exam) as $violation) {
            throw new ToolError((string) $violation->getMessage());
        }

        $this->slugger->assign($exam);
        $this->entityManager->persist($exam);
        $this->entityManager->flush();
        $this->usage->record($access->getUser(), UsageKind::ExamCreated);

        return $this->ownExams->describe($exam);
    }
}
