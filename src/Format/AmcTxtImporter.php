<?php

declare(strict_types=1);

namespace App\Format;

use App\Grading\Rules\QuestionRules;
use App\Grading\Rules\QuestionScorer;
use App\Grading\Rules\RuleException;

/**
 * Lit un sujet au format AMC-TXT d'Auto Multiple Choice.
 *
 *   Title: …            en-têtes « Clé: valeur » avant la première question (ignorés)
 *   # …                 commentaire
 *   *( Titre / *)       groupe de questions → section ; avec un texte avant la première question
 *                       (cas pratique), texte commun suivi de questions rattachées
 *   [== Titre ==]       titre → section
 *   * Énoncé            question à une réponse ; ** : plusieurs réponses
 *   *[ordered]{b=2}     options et barème après les étoiles
 *   *<lines=4> Énoncé   question ouverte
 *   + juste / - fausse  réponses, éventuellement précédées de [..] et {..}
 *   DefaultScoringS: …  barèmes par défaut (en-tête), repris comme barèmes de l'épreuve
 *
 * Les barèmes (question, réponse, défaut) sont repris tels quels ; les points d'une question sont ceux
 * d'une copie parfaite d'après son barème, comme dans AMC.
 *
 * Le texte suivant une ligne de question ou de réponse la prolonge. L'en-tête est facultatif.
 *
 * La ligne du fichier où commence chaque élément est gardée (ImportResult::$lines) pour situer les
 * erreurs ; ce qui est ignoré ou douteux est signalé avec sa ligne (ImportResult::$notes).
 */
final class AmcTxtImporter
{
    private const HEADER = '/^[A-Za-z][A-Za-z-]*:\s?/';
    private const IMAGE = '/!(?:\{[^}]*\})?\[[^\]]*\][^!]+!/u';

    public function parse(string $text): ImportResult
    {
        $items = [];
        $warnings = [];
        $question = null;
        $inHeader = true;
        $lastAnswer = null;
        $defaults = [];
        $globalScoring = false;
        $dropped = ['images' => 0, 'verbatim' => 0];
        $inVerbatim = false;
        $lines = [];
        $notes = [];
        $group = null;
        $n = 0;

        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            $line = rtrim($raw);
            ++$n;

            if ($inVerbatim) {
                if (str_starts_with(trim($line), '[/verbatim]')) {
                    $inVerbatim = false;
                } elseif (null !== $question) {
                    $this->append($items, $question, $lastAnswer, $line);
                }
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            if ($inHeader && preg_match('/^DefaultScoring([SM])\s*:\s*(.*)$/', $line, $m)) {
                $defaults['S' === $m[1] ? 'single' : 'multiple'] = trim($m[2]);
                continue;
            }
            if ($inHeader && preg_match('/^LaTeX-BeginDocument\s*:.*\\scoring\{/', $line)) {
                $globalScoring = true;
                continue;
            }
            $dropped['images'] += (int) preg_match_all(self::IMAGE, $line);
            if (str_starts_with(trim($line), '[verbatim]')) {
                $inVerbatim = true;
                ++$dropped['verbatim'];
                continue;
            }

            if (preg_match('/^\*\((?:\[[^\]]*\])?\s*(.*)$/u', $line, $m)) {
                $items[] = ['k' => 'sec', 't' => $this->inline($m[1])];
                $lines[] = $n;
                $group = array_key_last($items);
                $question = $lastAnswer = null;
                $inHeader = false;
            } elseif (str_starts_with($line, '*)')) {
                $question = $lastAnswer = $group = null;
            } elseif (preg_match('/^\[==\s*(.*?)\s*==\]\s*$/u', $line, $m)) {
                $items[] = ['k' => 'sec', 't' => $this->inline($m[1])];
                $lines[] = $n;
                $question = $lastAnswer = $group = null;
                $inHeader = false;
            } elseif (preg_match('/^(\*\*?)(?:<([^>]*)>)?(?:\[([^\]]*)\])?(?:<([^>]*)>)?(?:\{([^}]*)\})?\s*(.*)$/u', $line, $m)) {
                $inHeader = false;
                $open = $this->openOptions($m[2].','.$m[4]);
                $multiple = '**' === $m[1];
                $items[] = [
                    'k' => 'q',
                    'ty' => null !== $open ? 'o' : ($multiple ? 'm' : 'u'),
                    'p' => $this->scoring($m[5]) ?? 1.0,
                    'e' => $this->inline($m[6]),
                    // Question d'un groupe ouvert par un cas pratique : rattachée à son texte
                    'g' => null !== $group && 'grp' === $items[$group]['k'],
                    'a' => [],
                    'l' => $open ?? 5,
                    's' => trim($m[5]),
                ];
                $lines[] = $n;
                $question = array_key_last($items);
                $lastAnswer = null;
            } elseif (null !== $question && preg_match('/^([+-])(?:\[[^\]]*\])?(?:\{([^}]*)\})?\s*(.*)$/u', $line, $m)) {
                if ('o' === $items[$question]['ty']) {
                    // Cases du correcteur d'une question ouverte : Tickly les dessine lui-même, la plus haute donne les points
                    if (is_numeric(trim($m[2]))) {
                        $items[$question]['open'][] = (float) trim($m[2]);
                    }
                    continue;
                }
                $answer = $this->inline($m[3]);
                foreach ($items[$question]['a'] as $previous) {
                    if (mb_strtolower($previous['t']) === mb_strtolower($answer) && '' !== $answer) {
                        $notes[] = ['line' => $n, 'message' => \sprintf('la réponse « %s » est écrite deux fois dans la même question.', $this->excerpt($answer))];
                        break;
                    }
                }
                $items[$question]['a'][] = ['t' => $answer, 'ok' => '+' === $m[1]] + ('' !== trim($m[2]) ? ['s' => trim($m[2])] : []);
                $lastAnswer = array_key_last($items[$question]['a']);
            } elseif ($inHeader && preg_match(self::HEADER, $line)) {
                continue;
            } elseif (null !== $question && '' !== trim($line)) {
                $this->append($items, $question, $lastAnswer, $line);
            } elseif (null !== $group && '' !== trim($line)) {
                // Texte d'un groupe avant sa première question (cas pratique) : la section devient un texte commun
                if ('sec' === $items[$group]['k']) {
                    $items[$group] = ['k' => 'grp', 't' => $items[$group]['t'], 'x' => ''];
                }
                $items[$group]['x'] = ltrim($items[$group]['x']."\n".$this->inline($line));
            } elseif ('' !== trim($line) && (!$inHeader || preg_match('/^[+-]/', $line))) {
                $notes[] = ['line' => $n, 'message' => preg_match('/^[+-]/', $line)
                    ? 'réponse placée avant toute question : elle n\'est pas reprise.'
                    : \sprintf('texte hors d\'une question, non repris : « %s ».', $this->excerpt(trim($line)))];
            }
        }

        $number = 0;
        $withoutScoring = 0;
        $numbered = 0;
        foreach ($defaults as $type => $strategy) {
            [$defaults[$type], $skipped] = AmcScoring::toTickly($strategy);
            foreach ($skipped as $message) {
                $warnings[] = 'Barème par défaut : '.$message;
            }
            if ('' === $defaults[$type]) {
                unset($defaults[$type]);
            }
        }
        foreach ($items as $i => $item) {
            if ('q' !== $item['k']) {
                continue;
            }
            ++$number;
            $line = $lines[$i];
            // Numéro écrit à la main (« Q12 … ») : Tickly numérote lui-même les questions
            $statement = (string) preg_replace('/^Q\d+\s*[.:)\-–]?\s*/u', '', $item['e'], 1, $count);
            if (1 === $count && '' !== $statement) {
                $items[$i]['e'] = $item['e'] = $statement;
                ++$numbered;
            }
            if ('' === $item['e']) {
                $notes[] = ['line' => $line, 'message' => 'question sans énoncé.'];
            }
            if ('o' !== $item['ty'] && [] === $item['a']) {
                $notes[] = ['line' => $line, 'message' => 'question sans réponse proposée (lignes commençant par + ou -).'];
            } elseif ('o' !== $item['ty'] && [] === array_filter($item['a'], static fn (array $a): bool => $a['ok'])) {
                $notes[] = ['line' => $line, 'message' => 'aucune réponse juste (ligne commençant par +).'];
            }
            if ('u' === $item['ty'] && \count(array_filter($item['a'], static fn (array $a): bool => $a['ok'])) > 1) {
                $items[$i]['ty'] = $item['ty'] = 'm';
            }
            if ('o' === $item['ty']) {
                $items[$i]['p'] = [] !== ($item['open'] ?? []) ? max($item['open']) : $item['p'];
                unset($items[$i]['s'], $items[$i]['open']);
                continue;
            }
            if ('' === $item['s']) {
                unset($items[$i]['s']);
                $withoutScoring += 'm' === $item['ty'] && !isset($defaults['multiple']) && [] === array_filter($item['a'], static fn (array $a): bool => isset($a['s'])) ? 1 : 0;
            }
            $single = 'm' !== $item['ty'];
            if (isset($items[$i]['s'])) {
                [$items[$i]['s'], $skipped] = AmcScoring::toTickly($item['s']);
                foreach ($skipped as $message) {
                    $warnings[] = \sprintf('Question %d, barème : %s', $number, $message);
                }
                if ('' === $items[$i]['s']) {
                    unset($items[$i]['s']);
                }
            }
            foreach ($item['a'] as $a => $answer) {
                if (!isset($answer['s'])) {
                    continue;
                }
                [$items[$i]['a'][$a]['s'], $skipped] = AmcScoring::toTickly($answer['s'], true, $single);
                foreach ($skipped as $message) {
                    $warnings[] = \sprintf('Question %d, barème d\'une réponse : %s', $number, $message);
                }
                if ('' === $items[$i]['a'][$a]['s']) {
                    unset($items[$i]['a'][$a]['s']);
                }
            }
            $items[$i]['p'] = $this->points($items[$i], $defaults[$single ? 'single' : 'multiple'] ?? '') ?? $items[$i]['p'];
        }

        if ($withoutScoring > 0) {
            $warnings[] = \sprintf('%d question(s) à plusieurs réponses sans barème : AMC leur applique son barème par défaut, Tickly la règle de l\'épreuve.', $withoutScoring);
        }
        if ($numbered > 0) {
            $warnings[] = \sprintf('%d énoncé(s) commençaient par un numéro (Q1, Q2…) : il est retiré, Tickly numérote les questions lui-même.', $numbered);
        }
        if ($globalScoring) {
            $warnings[] = 'Le barème global (\\scoring{SUF=…} dans LaTeX-BeginDocument) n\'est pas repris : réglez la note finale à l\'étape Mise en page et barème.';
        }
        if ($dropped['images'] > 0) {
            $warnings[] = \sprintf('%d image(s) non reprise(s) : ajoutez-les dans l\'éditeur.', $dropped['images']);
        }
        if ($dropped['verbatim'] > 0) {
            $warnings[] = 'Les blocs [verbatim] sont repris comme du texte ordinaire.';
        }

        usort($notes, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return new ImportResult($items, $warnings, $defaults, $lines, $notes);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function append(array &$items, int $question, ?int $lastAnswer, string $line): void
    {
        $text = $this->inline(trim($line));
        if ('' === $text) {
            return;
        }
        if (null !== $lastAnswer) {
            $items[$question]['a'][$lastAnswer]['t'] .= ' '.$text;
        } else {
            $items[$question]['e'] = trim($items[$question]['e'].' '.$text);
        }
    }

    private function excerpt(string $text): string
    {
        return mb_strlen($text) > 60 ? rtrim(mb_substr($text, 0, 59)).'…' : $text;
    }

    /** Nombre de lignes d'une question ouverte (<lines=4>), ou null si ce n'en est pas une. */
    private function openOptions(string $options): ?int
    {
        if (!preg_match('/lines\s*=\s*(\d+)/', $options, $m)) {
            return null;
        }

        return max(1, min(40, (int) $m[1]));
    }

    /**
     * Points d'une copie parfaite d'après le barème (traduit) de la question ; null sans barème.
     *
     * @param array<string, mixed> $item
     */
    private function points(array $item, string $default): ?float
    {
        $answers = \is_array($item['a'] ?? null) ? $item['a'] : [];
        $strategy = \is_string($item['s'] ?? null) ? $item['s'] : '';
        $answerStrategies = array_map(static fn (array $a): string => \is_string($a['s'] ?? null) ? $a['s'] : '', $answers);
        if ('' === $strategy && '' === $default && [] === array_filter($answerStrategies)) {
            return null;
        }
        try {
            $max = (new QuestionScorer())->max(new QuestionRules(
                'm' === $item['ty'],
                array_map(static fn (array $a): bool => true === ($a['ok'] ?? false), $answers),
                array_values(array_filter([$default, $strategy])),
                $answerStrategies,
            ));
        } catch (RuleException) {
            return null;
        }

        return $max > 0 ? round($max, 4) : null;
    }

    /** Points de la question d'après le barème AMC : MAX, sinon haut, sinon b (repli si le calcul échoue). */
    private function scoring(string $scoring): ?float
    {
        foreach (['MAX', 'haut', 'b'] as $key) {
            if (preg_match('/(?:^|,)\s*'.$key.'\s*=\s*([\d.]+)/', $scoring, $m)) {
                return (float) $m[1];
            }
        }

        return null;
    }

    /** Mise en forme AMC → texte : gras, italique, code ; [[latex]] → $latex$ ; images retirées. */
    private function inline(string $text): string
    {
        $text = (string) preg_replace(self::IMAGE, '', $text);
        $text = (string) preg_replace('/\[\[(.+?)\]\]/u', '\$$1\$', $text);
        $text = (string) preg_replace(['/\[\*(.+?)\*\]/u', '/\[_(.+?)_\]/u', '/\[\/(.+?)\/\]/u'], '$1', $text);
        $text = (string) preg_replace('/\[\|(.+?)\|\]/u', '`$1`', $text);

        return trim($text);
    }
}
