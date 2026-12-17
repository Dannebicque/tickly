<?php

declare(strict_types=1);

namespace App\Format;

use App\Entity\ExamSettings;
use App\Exam\AnswerSheet;

/**
 * Sujet lu dans un fichier : éléments au modèle JSON de l'éditeur, et remarques
 * à montrer à l'enseignant (ce qui n'a pas pu être repris tel quel).
 *
 * @phpstan-type Item array<string, mixed>
 */
final readonly class ImportResult
{
    /**
     * @param list<array<string, mixed>>                                                        $items
     * @param list<string>                                                                      $warnings
     * @param array{single?: string, multiple?: string}                                         $scoring  barèmes par défaut de l'épreuve (DefaultScoringS/M d'AMC)
     * @param list<int>                                                                         $lines    ligne du fichier où commence chaque élément (même ordre que $items), si le lecteur la connaît
     * @param list<array{line: int, message: string}>                                           $notes    remarques situées dans le fichier (texte ignoré, doublons…)
     * @param array{shuffleQuestions?: bool, answerSheet?: 'separate'|'inline', idDigits?: int} $settings réglages de l'épreuve lus dans le fichier (en-tête AMC-TXT)
     */
    public function __construct(
        public array $items,
        public array $warnings = [],
        public array $scoring = [],
        public array $lines = [],
        public array $notes = [],
        public array $settings = [],
    ) {
    }

    /** Ligne du fichier où commence l'élément (position comptée à partir de 1), si elle est connue. */
    public function lineOf(int $position): ?int
    {
        return $this->lines[$position - 1] ?? null;
    }

    public function questionCount(): int
    {
        return \count(array_filter($this->items, static fn (array $item): bool => 'q' === ($item['k'] ?? null)));
    }

    /**
     * Reporte les réglages lus dans le fichier sur ceux de l'épreuve.
     *
     * @return list<string> ce qui a été réglé, en phrases courtes pour l'enseignant
     */
    public function applySettings(ExamSettings $settings): array
    {
        $done = [];
        if (isset($this->settings['answerSheet'])) {
            $settings->answerSheet = AnswerSheet::from($this->settings['answerSheet']);
            $done[] = \sprintf('feuille réponse « %s »', $settings->answerSheet->label());
        }
        if (isset($this->settings['shuffleQuestions'])) {
            $settings->shuffleQuestions = $this->settings['shuffleQuestions'];
            $inOrder = \count(array_filter($this->items, static fn (array $item): bool => 'sec' === ($item['k'] ?? null) && true === ($item['o'] ?? false)));
            $done[] = match (true) {
                !$settings->shuffleQuestions => 'questions dans l\'ordre du sujet',
                $inOrder > 0 => \sprintf('questions mélangées, sauf dans %d section%s', $inOrder, $inOrder > 1 ? 's' : ''),
                default => 'questions mélangées',
            };
        }
        if (isset($this->settings['idDigits'])) {
            $settings->idDigits = $this->settings['idDigits'];
            $done[] = \sprintf('numéro d\'élève à %d chiffres', $settings->idDigits);
        }
        $ordered = \count(array_filter($this->items, static fn (array $item): bool => 'q' === ($item['k'] ?? null) && true === ($item['o'] ?? false)));
        if ($ordered > 0) {
            $done[] = \sprintf('réponses dans l\'ordre pour %d question%s', $ordered, $ordered > 1 ? 's' : '');
        }

        return $done;
    }
}
