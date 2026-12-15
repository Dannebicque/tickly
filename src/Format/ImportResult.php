<?php

declare(strict_types=1);

namespace App\Format;

/**
 * Sujet lu dans un fichier : éléments au modèle JSON de l'éditeur, et remarques
 * à montrer à l'enseignant (ce qui n'a pas pu être repris tel quel).
 *
 * @phpstan-type Item array<string, mixed>
 */
final readonly class ImportResult
{
    /**
     * @param list<array<string, mixed>>                $items
     * @param list<string>                              $warnings
     * @param array{single?: string, multiple?: string} $scoring  barèmes par défaut de l'épreuve (DefaultScoringS/M d'AMC)
     * @param list<int>                                 $lines    ligne du fichier où commence chaque élément (même ordre que $items), si le lecteur la connaît
     * @param list<array{line: int, message: string}>   $notes    remarques situées dans le fichier (texte ignoré, doublons…)
     */
    public function __construct(
        public array $items,
        public array $warnings = [],
        public array $scoring = [],
        public array $lines = [],
        public array $notes = [],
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
}
