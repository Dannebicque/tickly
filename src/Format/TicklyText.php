<?php

declare(strict_types=1);

namespace App\Format;

/**
 * Format texte maison de Tickly, côté serveur. Même grammaire que assets/vue/lib/textFormat.js :
 *
 *   ## Titre                     ouvre une section
 *   >>> Titre                    ouvre un texte commun, suivi de son texte puis de ses questions
 *   <<<                          ferme le texte commun
 *   # Énoncé {options}           ouvre une question ; options : multiple | rédigée, 6 lignes | 2 pts
 *   + réponse juste / - réponse fausse
 */
final class TicklyText
{
    public function parse(string $text): ImportResult
    {
        $items = [];
        $question = null; // index de la question en cours dans $items
        $group = null;    // index du texte commun en cours
        $inGroup = false;

        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            $line = trim($raw);
            if (str_starts_with($line, '## ')) {
                $items[] = ['k' => 'sec', 't' => trim(mb_substr($line, 3))];
                $question = $group = null;
                $inGroup = false;
            } elseif (str_starts_with($line, '>>>')) {
                $items[] = ['k' => 'grp', 't' => trim(mb_substr($line, 3)), 'x' => ''];
                $group = array_key_last($items);
                $inGroup = true;
                $question = null;
            } elseif (str_starts_with($line, '<<<')) {
                $inGroup = false;
                $group = $question = null;
            } elseif (str_starts_with($line, '#')) {
                $statement = (string) preg_replace('/^#+\s*/', '', $line);
                $options = '';
                if (preg_match('/\{([^}]*)\}\s*$/u', $statement, $m, \PREG_OFFSET_CAPTURE)) {
                    $options = $m[1][0];
                    $statement = trim(substr($statement, 0, $m[0][1]));
                }
                $type = preg_match('/r[ée]dig|ouverte/iu', $options) ? 'o' : (preg_match('/multiple/i', $options) ? 'm' : 'u');
                $items[] = [
                    'k' => 'q',
                    'e' => $statement,
                    'ty' => $type,
                    'p' => preg_match('/([\d.,]+)\s*pt/u', $options, $p) ? (float) str_replace(',', '.', $p[1]) : 1.0,
                    'l' => preg_match('/(\d+)\s*ligne/u', $options, $l) ? (int) $l[1] : 5,
                    'g' => $inGroup,
                    'a' => [],
                ];
                $question = array_key_last($items);
                $group = null;
            } elseif (null !== $question && 'o' !== $items[$question]['ty'] && preg_match('/^[+\-−]\s?/u', $line)) {
                $items[$question]['a'][] = ['t' => (string) preg_replace('/^[+\-−]\s?/u', '', $line), 'ok' => str_starts_with($line, '+')];
            } elseif ('' !== $line) {
                if (null !== $question && [] === $items[$question]['a']) {
                    $items[$question]['e'] .= ' '.$line;
                } elseif (null !== $group) {
                    $items[$group]['x'] .= ('' !== $items[$group]['x'] ? ' ' : '').$line;
                }
            }
        }

        // Plusieurs réponses justes sans « multiple » : la question devient à choix multiple
        foreach ($items as $i => $item) {
            if ('q' === $item['k'] && 'u' === $item['ty'] && \count(array_filter($item['a'], static fn (array $a): bool => $a['ok'])) > 1) {
                $items[$i]['ty'] = 'm';
            }
        }

        return new ImportResult(array_values($items));
    }

    /** @param list<array<string, mixed>> $items modèle JSON de l'éditeur */
    public function serialize(array $items): string
    {
        $out = [];
        $inGroup = false;
        foreach ($items as $item) {
            $grouped = 'q' === $item['k'] && true === ($item['g'] ?? false);
            if ($inGroup && !$grouped) {
                $out[] = '<<<';
                $inGroup = false;
            }
            if ('sec' === $item['k']) {
                $out[] = '## '.self::string($item['t'] ?? '');
            } elseif ('grp' === $item['k']) {
                $body = self::string($item['x'] ?? '');
                $out[] = '>>> '.self::string($item['t'] ?? '').('' !== $body ? "\n".$body : '');
                $inGroup = true;
            } else {
                $type = $item['ty'] ?? 'u';
                $points = is_numeric($item['p'] ?? null) ? (float) $item['p'] : 1.0;
                $options = match ($type) {
                    'm' => 'multiple, ',
                    'o' => \sprintf('rédigée, %d lignes, ', is_numeric($item['l'] ?? null) ? (int) $item['l'] : 5),
                    default => '',
                }.self::pointsLabel($points);
                $answers = '';
                if ('o' !== $type && \is_array($item['a'] ?? null)) {
                    foreach ($item['a'] as $answer) {
                        $answers .= "\n".(true === ($answer['ok'] ?? false) ? '+ ' : '- ').self::string($answer['t'] ?? '');
                    }
                }
                $out[] = \sprintf('# %s {%s}%s', self::string($item['e'] ?? ''), $options, $answers);
            }
        }
        if ($inGroup) {
            $out[] = '<<<';
        }

        return implode("\n\n", $out);
    }

    /** « 1 pt », « 1,5 pt », « 2 pts » (comme pointsLabel() côté éditeur). */
    private static function pointsLabel(float $points): string
    {
        $number = rtrim(rtrim(number_format($points, 2, ',', ''), '0'), ',');

        return $number.' pt'.($points > 1 ? 's' : '');
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
