<?php

declare(strict_types=1);

namespace App\Format;

use App\Exam\AnswerLines;
use App\Exam\Appendices;
use App\Exam\RichText;

/**
 * Format texte maison de Tickly, côté serveur. Même grammaire que assets/vue/lib/textFormat.js :
 *
 *   ## Titre {dans l'ordre}      ouvre une section, suivie de sa consigne éventuelle ; « dans l'ordre » : questions non mélangées
 *   >>> Titre                    ouvre un texte commun, suivi de son texte puis de ses questions
 *   <<<                          ferme le texte commun
 *   # Énoncé {options}           ouvre une question ; options : multiple | rédigée, 6 lignes | 2 pts | dans l'ordre (réponses)
 *                                rédigée : « 6 lignes de 8 mm » (hauteur d'une ligne), « sans pointillés » (cadre vide)
 *   + réponse juste / - réponse fausse
 *   === Titre {clé}              ouvre une annexe, suivie de son texte ; [annexe:clé] y renvoie
 *
 * Code (App\Exam\RichText) : un bloc ``` … ``` se recopie tel quel, lignes et retraits compris,
 * dans l'énoncé ou le texte commun en cours ; ses lignes ne sont jamais lues comme des commandes.
 *
 * Barèmes détaillés (docs/specs/bareme.md), toujours en fin de ligne :
 *   # Énoncé {multiple, 2 pts, barème: retrait=3}
 *   + réponse {barème: juste=2}
 *   ## Titre {barème unique: juste=2, faux=-1; barème plusieurs: toutourien=3}
 *
 * Mise en forme (App\Exam\RichText) : **gras**, *italique*, `code`, formules $…$.
 */
final class TicklyText
{
    private const string SECTION_OPTIONS = '/\s*\{\s*((?:dans\s+l[\'’]ordre|barème\s+(?:unique|plusieurs)\s*:)[^}]*)\}\s*$/u';
    private const string IN_ORDER = '/dans\s+l[\'’]ordre/u';
    private const string ANSWER_SCORING = '/\s*\{\s*barème\s*:\s*([^}]*)\}\s*$/u';
    private const string OPTION_SCORING = '/(?:^|,)\s*barème\s*:\s*(.*)$/u';

    public function parse(string $text): ImportResult
    {
        $items = [];
        $question = null; // index de la question en cours dans $items
        $group = null;    // index du texte commun en cours
        $inGroup = false;
        $inCode = false;
        $afterCode = false;

        // Ajoute une ligne à l'énoncé ou au texte commun : espace d'ordinaire, saut de ligne autour du code
        $append = static function (string $current, string $line, bool $code, bool $afterCode): string {
            $line = $code ? $line : trim($line);
            if ('' === $current) {
                return $line;
            }

            return $current.($code || $afterCode ? "\n" : ' ').$line;
        };

        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            $line = trim($raw);
            $target = null !== $question && [] === $items[$question]['a'] ? $question : (null === $question && null !== $group ? $group : null);
            if (null !== $target && ($inCode || RichText::isFence($line))) {
                $key = $target === $question ? 'e' : 'x';
                $items[$target][$key] = $append($items[$target][$key], $raw, true, $afterCode);
                if (RichText::isFence($line)) {
                    $inCode = !$inCode;
                }
                $afterCode = !$inCode;
                continue;
            }
            if (str_starts_with($line, '## ')) {
                $title = trim(mb_substr($line, 3));
                $section = [];
                if (preg_match(self::SECTION_OPTIONS, $title, $m, \PREG_OFFSET_CAPTURE)) {
                    $title = trim(substr($title, 0, $m[0][1]));
                    foreach (explode(';', $m[1][0]) as $part) {
                        if (preg_match('/barème\s+(unique|plusieurs)\s*:\s*(.*)$/u', trim($part), $s) && '' !== trim($s[2])) {
                            $section['unique' === $s[1] ? 'ss' : 'sm'] = trim($s[2]);
                        } elseif (preg_match(self::IN_ORDER, $part)) {
                            $section['o'] = true;
                        }
                    }
                }
                // Le texte qui suit le titre, avant la première question, est la consigne de la section
                $items[] = ['k' => 'sec', 't' => $title, 'x' => ''] + $section;
                $question = null;
                $group = array_key_last($items);
                $inGroup = false;
            } elseif (str_starts_with($line, '>>>')) {
                $items[] = ['k' => 'grp', 't' => trim(mb_substr($line, 3)), 'x' => ''];
                $group = array_key_last($items);
                $inGroup = true;
                $question = null;
            } elseif (str_starts_with($line, '===')) {
                $title = trim(mb_substr($line, 3));
                $key = $title;
                if (preg_match('/\{\s*([^}]*?)\s*\}\s*$/u', $title, $m, \PREG_OFFSET_CAPTURE)) {
                    $key = $m[1][0];
                    $title = trim(substr($title, 0, $m[0][1]));
                }
                $items[] = ['k' => 'ann', 'id' => Appendices::freeKey($items, $key), 't' => $title, 'x' => ''];
                $group = array_key_last($items);
                $inGroup = false;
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
                $scoring = '';
                if (preg_match(self::OPTION_SCORING, $options, $s, \PREG_OFFSET_CAPTURE)) {
                    $scoring = trim($s[1][0]);
                    $options = substr($options, 0, $s[0][1]);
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
                ] + ('o' === $type ? self::answerLines($options) : []) + ('' !== $scoring ? ['s' => $scoring] : []) + ('o' !== $type && preg_match(self::IN_ORDER, $options) ? ['o' => true] : []);
                $question = array_key_last($items);
                $group = null;
            } elseif (null !== $question && 'o' !== $items[$question]['ty'] && preg_match('/^[+\-−]\s?/u', $line)) {
                $answer = (string) preg_replace('/^[+\-−]\s?/u', '', $line);
                $scoring = '';
                if (preg_match(self::ANSWER_SCORING, $answer, $s, \PREG_OFFSET_CAPTURE)) {
                    $scoring = trim($s[1][0]);
                    $answer = rtrim(substr($answer, 0, $s[0][1]));
                }
                $items[$question]['a'][] = ['t' => $answer, 'ok' => str_starts_with($line, '+')] + ('' !== $scoring ? ['s' => $scoring] : []);
            } elseif ('' !== $line) {
                if (null !== $question && [] === $items[$question]['a']) {
                    $items[$question]['e'] = $append($items[$question]['e'], $line, false, $afterCode);
                } elseif (null !== $group) {
                    $items[$group]['x'] = $append($items[$group]['x'], $line, false, $afterCode);
                }
            }
            if ('' !== $line) {
                $afterCode = false;
            }
        }

        // Plusieurs réponses justes sans « multiple » : la question devient à choix multiple
        foreach ($items as $i => $item) {
            if ('sec' === $item['k'] && '' === $item['x']) {
                unset($items[$i]['x']);
            }
            if ('q' === $item['k'] && 'u' === $item['ty'] && \count(array_filter($item['a'], static fn (array $a): bool => $a['ok'])) > 1) {
                $items[$i]['ty'] = 'm';
            }
        }

        return new ImportResult($items);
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
                $options = true === ($item['o'] ?? false) ? ['dans l\'ordre'] : [];
                foreach (['ss' => 'unique', 'sm' => 'plusieurs'] as $key => $label) {
                    if ('' !== self::string($item[$key] ?? '')) {
                        $options[] = 'barème '.$label.': '.self::string($item[$key]);
                    }
                }
                $intro = self::string($item['x'] ?? '');
                $out[] = '## '.self::string($item['t'] ?? '').([] !== $options ? ' {'.implode('; ', $options).'}' : '').('' !== $intro ? "\n".$intro : '');
            } elseif ('grp' === $item['k']) {
                $body = self::string($item['x'] ?? '');
                $out[] = '>>> '.self::string($item['t'] ?? '').('' !== $body ? "\n".$body : '');
                $inGroup = true;
            } elseif ('ann' === $item['k']) {
                $title = self::string($item['t'] ?? '');
                $body = self::string($item['x'] ?? '');
                $out[] = '=== '.('' !== $title ? $title.' ' : '').'{'.self::string($item['id'] ?? '').'}'.('' !== $body ? "\n".$body : '');
            } else {
                $type = $item['ty'] ?? 'u';
                $points = is_numeric($item['p'] ?? null) ? (float) $item['p'] : 1.0;
                $options = match ($type) {
                    'm' => 'multiple, ',
                    'o' => 'rédigée, '.self::answerLinesLabel($item).', ',
                    default => '',
                }.self::pointsLabel($points).('o' !== $type && true === ($item['o'] ?? false) ? ', dans l\'ordre' : '')
                    .('o' !== $type && '' !== self::string($item['s'] ?? '') ? ', barème: '.self::string($item['s']) : '');
                $answers = '';
                if ('o' !== $type && \is_array($item['a'] ?? null)) {
                    foreach ($item['a'] as $answer) {
                        $scoring = self::string($answer['s'] ?? '');
                        $answers .= "\n".(true === ($answer['ok'] ?? false) ? '+ ' : '- ').self::string($answer['t'] ?? '').('' !== $scoring ? ' {barème: '.$scoring.'}' : '');
                    }
                }
                // Options sur la première ligne ; un énoncé qui commence par du code laisse cette ligne vide
                $statement = self::string($item['e'] ?? '');
                $lines = explode("\n", $statement);
                $first = array_shift($lines);
                $out[] = RichText::isFence($first)
                    ? \sprintf("# {%s}\n%s%s", $options, $statement, $answers)
                    : \sprintf('# %s {%s}%s%s', $first, $options, [] !== $lines ? "\n".implode("\n", $lines) : '', $answers);
            }
        }
        if ($inGroup) {
            $out[] = '<<<';
        }

        return implode("\n\n", $out);
    }

    /**
     * Hauteur et pointillés des lignes d'une question rédigée : « 6 lignes de 8 mm, sans pointillés ».
     * Une option absente reste absente : la copie prend la valeur par défaut.
     *
     * @return array{lh?: float, d?: bool}
     */
    private static function answerLines(string $options): array
    {
        $out = [];
        if (preg_match('/\d+\s*lignes?\s+de\s+(\d+(?:[.,]\d+)?)\s*(mm|cm)\b/iu', $options, $h)) {
            $out['lh'] = AnswerLines::clampHeight(AnswerLines::millimetres($h[1].$h[2]) ?? AnswerLines::DEFAULT_HEIGHT);
        }
        if (preg_match('/sans\s+pointill|cadre\s+vide/iu', $options)) {
            $out['d'] = false;
        } elseif (preg_match('/pointill/iu', $options)) {
            $out['d'] = true;
        }

        return $out;
    }

    /** @param array<mixed> $item */
    private static function answerLinesLabel(array $item): string
    {
        $label = \sprintf('%d lignes', is_numeric($item['l'] ?? null) ? (int) $item['l'] : AnswerLines::DEFAULT_COUNT);
        if (is_numeric($item['lh'] ?? null)) {
            $label .= ' de '.rtrim(rtrim(number_format((float) $item['lh'], 1, ',', ''), '0'), ',').' mm';
        }
        if (\is_bool($item['d'] ?? null)) {
            $label .= $item['d'] ? ', pointillés' : ', sans pointillés';
        }

        return $label;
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
