<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\ScanPage;

/**
 * Ce qui est coché sur une copie, question par question, une fois les décisions de la vérification appliquées.
 */
final class CopyMarks
{
    /**
     * @param iterable<ScanPage> $pages pages lues d'une même copie
     *
     * @return array<int, array{answers: list<int>, grades: list<float>, doubtful: bool}> par numéro de question sur la copie
     */
    public static function of(iterable $pages): array
    {
        $marks = [];
        foreach ($pages as $page) {
            $decisions = $page->getDecisions();
            foreach ($page->getBoxes() as $index => $box) {
                $kind = $box['kind'] ?? null;
                $question = $box['question'] ?? null;
                if (!\in_array($kind, ['answer', 'grade'], true) || !\is_int($question)) {
                    continue;
                }
                $marks[$question] ??= ['answers' => [], 'grades' => [], 'doubtful' => false];
                $decided = $decisions['box:'.$index] ?? null;
                $state = $box['state'] ?? 'empty';
                if (!\is_bool($decided) && 'doubtful' === $state) {
                    $marks[$question]['doubtful'] = true;
                }
                if (!(\is_bool($decided) ? $decided : 'checked' === $state)) {
                    continue;
                }
                if ('answer' === $kind) {
                    $marks[$question]['answers'][] = (int) ($box['answer'] ?? 0);
                } else {
                    $marks[$question]['grades'][] = (float) str_replace(',', '.', (string) ($box['value'] ?? '0'));
                }
            }

            // Plusieurs cases à une question à réponse unique : l'enseignant a gardé l'une, ou aucune
            foreach ($decisions as $key => $value) {
                if (str_starts_with((string) $key, 'q:') && (\is_int($value) || null === $value)) {
                    $question = (int) substr((string) $key, 2);
                    $marks[$question] ??= ['answers' => [], 'grades' => [], 'doubtful' => false];
                    $marks[$question]['answers'] = null === $value ? [] : [$value];
                }
            }
        }

        return $marks;
    }
}
