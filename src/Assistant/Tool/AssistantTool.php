<?php

declare(strict_types=1);

namespace App\Assistant\Tool;

use App\Assistant\ToolError;
use App\Entity\AssistantAccess;
use Mcp\Schema\Tool;

/**
 * Ce qu'un assistant IA peut faire dans Tickly. Règles communes à tous les outils :
 * seulement les épreuves du compte, jamais d'élève, de copie, de scan ni de note, rien n'est supprimé,
 * et aucune question n'entre dans un sujet sans l'accord de l'enseignant (App\Entity\QuestionProposal).
 */
interface AssistantTool
{
    /** Nom, description et schéma des paramètres, lus par l'assistant. */
    public function definition(): Tool;

    /**
     * @param array<string, mixed> $arguments déjà conformes au schéma
     *
     * @return array<string, mixed> résultat rendu à l'assistant, en JSON
     *
     * @throws ToolError
     */
    public function run(AssistantAccess $access, array $arguments): array;
}
