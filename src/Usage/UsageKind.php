<?php

declare(strict_types=1);

namespace App\Usage;

/**
 * Ce qui est compté pour le tableau de bord d'usage. Jamais de contenu : un type et un nombre.
 */
enum UsageKind: string
{
    case ExamCreated = 'epreuve-creee';
    case CopiesGenerated = 'copies-generees';
    case PagesRead = 'pages-lues';
    case GradesExported = 'notes-exportees';
    case AnnotatedCopies = 'copies-annotees';
    case AssistantQuestions = 'questions-assistant';

    public function label(): string
    {
        return match ($this) {
            self::ExamCreated => 'Épreuves créées',
            self::CopiesGenerated => 'Copies générées',
            self::PagesRead => 'Pages de scans lues',
            self::GradesExported => 'Exports de notes',
            self::AnnotatedCopies => 'Téléchargements de copies annotées',
            self::AssistantQuestions => 'Questions proposées par une IA, ajoutées',
        };
    }
}
