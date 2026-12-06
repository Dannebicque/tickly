<?php

declare(strict_types=1);

namespace App\Format;

/**
 * Lit un sujet au format GIFT (Moodle).
 *
 *   // commentaire                     $CATEGORY: chemin → section
 *   ::Titre:: Énoncé { =juste ~fausse }           une réponse
 *   Énoncé { ~%50%a ~%50%b ~%-100%c }             plusieurs réponses (poids)
 *   Énoncé { T } / { F }                          vrai / faux
 *   Énoncé { }                                    réponse rédigée
 *
 * Les questions sont séparées par une ligne vide. Les réponses courtes,
 * numériques et d'association n'ont pas d'équivalent sur papier : elles sont
 * reprises en réponse rédigée, et signalées.
 */
final class GiftImporter
{
    public function parse(string $text): ImportResult
    {
        $items = [];
        $converted = [];

        foreach ($this->blocks($text) as $block) {
            if (preg_match('/^\$CATEGORY:\s*(.+)$/u', $block, $m)) {
                $path = explode('/', trim($m[1]));
                $items[] = ['k' => 'sec', 't' => trim((string) end($path))];
                continue;
            }

            $title = '';
            if (preg_match('/^::(.*?)::/su', $block, $m)) {
                $title = trim($this->unescape($m[1]));
                $block = substr($block, \strlen($m[0]));
            }
            $block = (string) preg_replace('/^\s*\[(?:html|moodle|plain|markdown)\]/u', '', $block);

            $open = $this->findUnescaped($block, '{');
            $close = false === $open ? false : $this->findUnescaped($block, '}', $open);
            if (false === $open || false === $close) {
                // Pas de réponses : texte de description → texte commun
                $items[] = ['k' => 'grp', 't' => $title, 'x' => $this->clean($block)];
                continue;
            }

            $before = trim(substr($block, 0, $open));
            $after = trim(substr($block, $close + 1));
            $statement = $this->clean($before.('' !== $after ? ' ___ '.$after : ''));
            $answers = trim(substr($block, $open + 1, $close - $open - 1));

            $question = $this->question($statement, $answers);
            if (null === $question) {
                $converted[] = '' !== $title ? $title : mb_strimwidth($statement, 0, 40, '…');
                $question = ['k' => 'q', 'ty' => 'o', 'p' => 1.0, 'e' => $statement, 'g' => false, 'a' => [], 'l' => 3];
            }
            $items[] = $question;
        }

        $warnings = [];
        if ([] !== $converted) {
            $warnings[] = \sprintf('%d question(s) sans choix à cocher (réponse courte, numérique ou association) reprises en réponse rédigée : %s.', \count($converted), implode(' ; ', $converted));
        }

        return new ImportResult($items, $warnings);
    }

    /** @return array<string, mixed>|null null si la question n'est pas un choix à cocher */
    private function question(string $statement, string $answers): ?array
    {
        if ('' === $answers) {
            return ['k' => 'q', 'ty' => 'o', 'p' => 1.0, 'e' => $statement, 'g' => false, 'a' => [], 'l' => 5];
        }
        if (preg_match('/^(T|TRUE|F|FALSE)\b/i', $answers, $m)) {
            $true = \in_array(strtoupper($m[1]), ['T', 'TRUE'], true);

            return ['k' => 'q', 'ty' => 'u', 'p' => 1.0, 'e' => $statement, 'g' => false, 'a' => [['t' => 'Vrai', 'ok' => $true], ['t' => 'Faux', 'ok' => !$true]]];
        }
        if (str_starts_with($answers, '#') || str_contains($answers, '->')) {
            return null;
        }

        // Découpe sur = et ~ non échappés
        $parts = preg_split('/(?<!\\\\)(?=[=~])/u', $answers, flags: \PREG_SPLIT_NO_EMPTY) ?: [];
        $choices = [];
        $weighted = false;
        foreach ($parts as $part) {
            $part = trim($part);
            if ('' === $part || !\in_array($part[0], ['=', '~'], true)) {
                continue;
            }
            $sign = $part[0];
            $body = trim(substr($part, 1));
            $weight = null;
            if (preg_match('/^%(-?[\d.]+)%/', $body, $w)) {
                $weight = (float) $w[1];
                $body = substr($body, \strlen($w[0]));
                $weighted = true;
            }
            $feedback = $this->findUnescaped($body, '#');
            if (false !== $feedback) {
                $body = substr($body, 0, $feedback);
            }
            $choices[] = ['t' => $this->clean($body), 'ok' => '=' === $sign || ($weight ?? 0) > 0, 'sign' => $sign];
        }

        if ([] === $choices || !\in_array('~', array_column($choices, 'sign'), true)) {
            return null; // que des « = » : réponse courte
        }

        $correct = \count(array_filter($choices, static fn (array $c): bool => $c['ok']));

        return [
            'k' => 'q',
            'ty' => $weighted || $correct > 1 ? 'm' : 'u',
            'p' => 1.0,
            'e' => $statement,
            'g' => false,
            'a' => array_map(static fn (array $c): array => ['t' => $c['t'], 'ok' => $c['ok']], $choices),
        ];
    }

    /** @return list<string> questions séparées par des lignes vides, sans commentaires */
    private function blocks(string $text): array
    {
        $lines = array_filter(preg_split('/\R/u', $text) ?: [], static fn (string $l): bool => !str_starts_with(ltrim($l), '//'));
        $blocks = preg_split('/\n\s*\n/u', implode("\n", $lines)) ?: [];

        return array_values(array_filter(array_map('trim', $blocks), static fn (string $b): bool => '' !== $b));
    }

    private function findUnescaped(string $text, string $char, int $offset = 0): int|false
    {
        for ($i = $offset, $n = \strlen($text); $i < $n; ++$i) {
            if ('\\' === $text[$i]) {
                ++$i;
                continue;
            }
            if ($char === $text[$i]) {
                return $i;
            }
        }

        return false;
    }

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $this->unescape($text)));
    }

    private function unescape(string $text): string
    {
        return (string) preg_replace('/\\\\([~=#{}:\\\\])/u', '$1', $text);
    }
}
