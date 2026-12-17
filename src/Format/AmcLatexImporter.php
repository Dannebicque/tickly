<?php

declare(strict_types=1);

namespace App\Format;

/**
 * Lit un sujet LaTeX d'Auto Multiple Choice (fichier .tex, ou seulement ses questions) :
 *
 *   \element{groupe}{ … }                    questions d'un groupe, insérées par \insertgroup{groupe}
 *   \shufflegroup{groupe}                    groupe mélangé (sinon questions dans l'ordre)
 *   \section*{Titre}                         titre → section (avec le groupe qui suit, s'il y en a un)
 *   \begin{question}{id} … \end{question}    question à une réponse ; questionmult(x) : plusieurs réponses
 *   \bareme{b=2,m=-1} ou \scoring{…}         barème de la question, ou de la réponse qui le précède
 *   \begin{choices}[o] … \end{choices}       réponses ([o] : dans l'ordre) ; aussi choiceshoriz, reponses
 *   \correctchoice{…} / \wrongchoice{…}      réponses (\bonne et \mauvaise en français)
 *   \AMCOpen{lines=4}{…\scoring{2}}          question ouverte, notée par le correcteur
 *   \baremeDefautS{…}, \scoringDefaultM{…}   barèmes par défaut ; \AMCcodeGridInt{etu}{8} : numéro d'élève
 *
 * Le sujet est réécrit en AMC-TXT, ligne par ligne, puis lu par AmcTxtImporter : même traduction
 * des textes et des barèmes, mêmes contrôles. Chaque ligne réécrite garde la ligne du fichier .tex
 * dont elle vient : erreurs et remarques sont situées dans le fichier de l'enseignant.
 *
 * Rien n'est exécuté. Le texte hors des questions (en-tête de la copie, champ du nom, consignes de
 * mise en page) n'est pas repris : Tickly met la copie en page lui-même.
 */
final readonly class AmcLatexImporter
{
    private const SCORING = '/\G\s*\\\\(?:bareme|scoring)\s*\{/';
    private const CHOICES = '/\\\\begin\{(choices|choiceshoriz|reponses|reponseshoriz)\}(?:\[([^\]]*)\])?/';
    private const CHOICE = '/\\\\(correctchoice|wrongchoice|bonne|mauvaise)\s*(?:\[[^\]]*\])?\s*\{/';

    public function __construct(
        private AmcTxtImporter $amcTxt = new AmcTxtImporter(),
    ) {
    }

    public function parse(string $text): ImportResult
    {
        $source = $this->withoutComments(str_replace("\r\n", "\n", $text));
        $warnings = [];
        $notes = [];
        /** @var list<array{string, int}> $out lignes AMC-TXT et ligne du fichier .tex d'où elles viennent */
        $out = [];

        // Groupes : \element{nom}{…}, où qu'ils soient ; leur place est donnée par \insertgroup
        $groups = [];
        $groupLines = [];
        $blanked = $source;
        $offset = 0;
        while (preg_match('/\\\\element\s*\{([^}]*)\}\s*\{/', $source, $m, \PREG_OFFSET_CAPTURE, $offset)) {
            $open = $m[0][1] + \strlen($m[0][0]) - 1;
            $close = $this->closing($source, $open);
            if (null === $close) {
                $notes[] = ['line' => $this->line($source, $m[0][1]), 'message' => \sprintf('le groupe « %s » n\'est pas refermé (accolade manquante) : il n\'est pas repris.', trim($m[1][0]))];
                break;
            }
            $name = trim($m[1][0]);
            $groupLines[$name] ??= $this->line($source, $m[0][1]);
            $groups[$name] = [...$groups[$name] ?? [], ...$this->questions($source, $open + 1, $close, $notes)];
            $blanked = substr_replace($blanked, (string) preg_replace('/[^\n]/', ' ', substr($source, $m[0][1], $close + 1 - $m[0][1])), $m[0][1], $close + 1 - $m[0][1]);
            $offset = $close + 1;
        }
        preg_match_all('/\\\\shufflegroup\s*\{([^}]*)\}/', $source, $shuffled);
        $shuffled = array_map('trim', $shuffled[1]);

        // En-tête AMC-TXT : réglages lus dans le préambule et le corps
        $header = static function (string $line, int $at) use (&$out): void {
            $out[] = [$line, $at];
        };
        $header('LaTeX: 1', 1);
        if (!preg_match('/\\\\usepackage\s*\[[^\]]*\bcompletemulti\b/', $source)) {
            $header('CompleteMulti: 0', 1);
        }
        foreach (['S' => 'DefaultScoringS', 'M' => 'DefaultScoringM'] as $suffix => $option) {
            if (preg_match('/\\\\(?:baremeDefaut|scoringDefault)'.$suffix.'\s*\{/', $source, $m, \PREG_OFFSET_CAPTURE)) {
                $open = $m[0][1] + \strlen($m[0][0]) - 1;
                $close = $this->closing($source, $open);
                if (null !== $close) {
                    $header($option.': '.trim((string) preg_replace('/\s+/', ' ', substr($source, $open + 1, $close - $open - 1))), $this->line($source, $m[0][1]));
                }
            }
        }
        if (preg_match('/\\\\AMCcode(?:GridInt)?\s*\{[^}]*\}\s*\{(\d+)\}/', $source, $m, \PREG_OFFSET_CAPTURE)) {
            $header('Code: '.$m[1][0], $this->line($source, $m[0][1]));
        }
        if (preg_match('/\\\\usepackage\s*\[[^\]]*\bseparateanswersheet\b|\\\\AMCformBegin/', $source, $m, \PREG_OFFSET_CAPTURE)) {
            $header('SeparateAnswerSheet: 1', $this->line($source, $m[0][1]));
        }
        if ([] !== $groups) {
            $header('ShuffleQuestions: '.([] !== $shuffled ? '1' : '0'), 1);
        }

        // Corps : sections, groupes insérés et questions, dans l'ordre du fichier
        $start = 0;
        $end = \strlen($blanked);
        if (preg_match('/\\\\begin\{document\}/', $blanked, $m, \PREG_OFFSET_CAPTURE)) {
            $start = $m[0][1] + \strlen($m[0][0]);
            $end = strpos($blanked, '\\end{document}', $start) ?: $end;
            $warnings[] = 'Le texte hors des questions (en-tête de la copie, champ du nom, consignes de mise en page) n\'est pas repris : Tickly met la copie en page lui-même.';
        }
        $title = null;
        $inserted = [];
        $pos = $start;
        $pattern = '/\\\\(?:sub)*section\*?\s*\{|\\\\insertgroup\s*(?:\[(\d+)\])?\s*\{([^}]*)\}|\\\\begin\{(questionmultx|questionmult|question)\}/';
        while ($pos < $end && preg_match($pattern, $blanked, $m, \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL, $pos) && $m[0][1] < $end) {
            $at = $this->line($blanked, (int) $m[0][1]);
            if (str_contains((string) $m[0][0], 'section')) {
                $open = (int) $m[0][1] + \strlen((string) $m[0][0]) - 1;
                $close = $this->closing($blanked, $open) ?? $open;
                if (null !== $title) {
                    $out[] = ['[== '.$title[0].' ==]', $title[1]];
                }
                $title = [trim((string) preg_replace('/\s+/', ' ', substr($blanked, $open + 1, $close - $open - 1))), $at];
                $pos = $close + 1;
            } elseif (null !== $m[2][0]) {
                $name = trim($m[2][0]);
                $pos = (int) $m[0][1] + \strlen((string) $m[0][0]);
                if (!isset($groups[$name])) {
                    $notes[] = ['line' => $at, 'message' => \sprintf('le groupe « %s » est inséré mais n\'est défini par aucun \\element : rien n\'est repris ici.', $name)];
                    continue;
                }
                $inserted[$name] = true;
                if (null !== $m[1][0] && (int) $m[1][0] < \count($groups[$name])) {
                    $warnings[] = \sprintf('\\insertgroup[%1$d]{%2$s} : AMC tire au hasard %1$d question%3$s sur les %4$d du groupe. Tickly les reprend toutes : retirez celles en trop.', (int) $m[1][0], $name, (int) $m[1][0] > 1 ? 's' : '', \count($groups[$name]));
                }
                $this->group($out, $groups[$name], \in_array($name, $shuffled, true), [] !== $shuffled, $title, $at);
                $title = null;
            } else {
                if (null !== $title) {
                    $out[] = ['[== '.$title[0].' ==]', $title[1]];
                    $title = null;
                }
                $close = strpos($blanked, '\\end{'.$m[3][0].'}', (int) $m[0][1]);
                if (false === $close) {
                    $notes[] = ['line' => $at, 'message' => \sprintf('question non refermée (\\end{%s} manquant) : elle n\'est pas reprise.', $m[3][0])];
                    break;
                }
                foreach ($this->questions($blanked, (int) $m[0][1], $close + \strlen('\\end{'.$m[3][0].'}'), $notes) as $question) {
                    array_push($out, ...$question);
                }
                $pos = $close + 1;
            }
        }
        if (null !== $title && [] !== array_filter($out, static fn (array $l): bool => str_starts_with($l[0], '*'))) {
            $out[] = ['[== '.$title[0].' ==]', $title[1]];
        }

        // Fichier de questions seules (sans \insertgroup) : les groupes dans l'ordre où ils sont écrits
        foreach ($groups as $name => $questions) {
            if (!isset($inserted[$name])) {
                if ([] !== $inserted) {
                    $notes[] = ['line' => $groupLines[$name], 'message' => \sprintf('le groupe « %s » n\'est inséré nulle part (\\insertgroup) : ses questions sont ajoutées à la fin.', $name)];
                }
                $this->group($out, $questions, \in_array($name, $shuffled, true), [] !== $shuffled, null, 1);
            }
        }

        $result = $this->amcTxt->parse(implode("\n", array_column($out, 0)));
        $map = array_column($out, 1);
        $lineOf = static fn (int $line): int => $map[$line - 1] ?? $line;
        foreach ($result->notes as $note) {
            // Messages d'AMC-TXT (« ligne commençant par + ») dits avec les commandes LaTeX
            $notes[] = ['line' => $lineOf($note['line']), 'message' => strtr($note['message'], [
                '(lignes commençant par + ou -)' => '(\\correctchoice ou \\wrongchoice)',
                '(ligne commençant par +)' => '(\\correctchoice)',
            ])];
        }
        usort($notes, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return new ImportResult(
            $result->items,
            [...array_values(array_filter($result->warnings, static fn (string $w): bool => !str_contains($w, '[verbatim]'))), ...$warnings],
            $result->scoring,
            array_map($lineOf, $result->lines),
            $notes,
            $result->settings,
        );
    }

    /**
     * Questions d'un groupe, en AMC-TXT. Un groupe s'écrit *( … *) quand il a un titre, ou quand
     * son ordre diffère de celui des autres questions ; sinon ses questions sont écrites telles quelles.
     *
     * @param list<array{string, int}>       $out
     * @param list<list<array{string, int}>> $questions
     * @param array{string, int}|null        $title
     */
    private function group(array &$out, array $questions, bool $shuffle, bool $anyShuffled, ?array $title, int $at): void
    {
        $wrapped = null !== $title || $shuffle !== $anyShuffled;
        if ($wrapped) {
            $out[] = ['*('.\sprintf('[shuffle=%s]', $shuffle ? 'true' : 'false').(null !== $title ? ' '.$title[0] : ''), $title[1] ?? $at];
        }
        foreach ($questions as $question) {
            array_push($out, ...$question);
        }
        if ($wrapped) {
            $out[] = ['*)', $title[1] ?? $at];
        }
    }

    /**
     * Les questions (environnements question, questionmult, questionmultx) entre deux positions.
     *
     * @param list<array{line: int, message: string}> $notes
     *
     * @return list<list<array{string, int}>> chaque question en lignes AMC-TXT
     */
    private function questions(string $source, int $from, int $to, array &$notes): array
    {
        $questions = [];
        $pos = $from;
        while (preg_match('/\\\\begin\{(questionmultx|questionmult|question)\}\s*\{[^}]*\}/', $source, $m, \PREG_OFFSET_CAPTURE, $pos) && $m[0][1] < $to) {
            $env = $m[1][0];
            $bodyStart = $m[0][1] + \strlen($m[0][0]);
            $close = strpos($source, '\\end{'.$env.'}', $bodyStart);
            if (false === $close || $close > $to) {
                $notes[] = ['line' => $this->line($source, $m[0][1]), 'message' => \sprintf('question non refermée (\\end{%s} manquant) : elle n\'est pas reprise.', $env)];
                break;
            }
            $questions[] = $this->question($source, $bodyStart, $close, 'question' !== $env, $this->line($source, $m[0][1]), $notes);
            $pos = $close + \strlen('\\end{'.$env.'}');
        }

        return $questions;
    }

    /**
     * Une question en AMC-TXT : « *[ordered]{barème} énoncé », puis ses réponses « + » et « - ».
     *
     * @param list<array{line: int, message: string}> $notes
     *
     * @return list<array{string, int}>
     */
    private function question(string $source, int $start, int $end, bool $multiple, int $line, array &$notes): array
    {
        $body = substr($source, $start, $end - $start);
        $scoring = '';
        $options = '';
        $answers = [];
        $statementEnd = \strlen($body);

        if (preg_match(self::CHOICES, $body, $c, \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL)) {
            $statementEnd = (int) $c[0][1];
            $choicesEnd = strpos($body, '\\end{'.$c[1][0].'}', $statementEnd) ?: \strlen($body);
            if (str_contains((string) $c[2][0], 'o')) {
                $options = '[ordered]';
            }
            $pos = $statementEnd + \strlen((string) $c[0][0]);
            while (preg_match(self::CHOICE, $body, $a, \PREG_OFFSET_CAPTURE, $pos) && $a[0][1] < $choicesEnd) {
                $open = $a[0][1] + \strlen($a[0][0]) - 1;
                $close = $this->closing($body, $open) ?? $choicesEnd;
                $answer = ['ok' => \in_array($a[1][0], ['correctchoice', 'bonne'], true), 'text' => substr($body, $open + 1, $close - $open - 1), 'at' => $start + $open + 1, 'scoring' => ''];
                $pos = $close + 1;
                if (preg_match(self::SCORING, $body, $s, 0, $pos)) {
                    $sOpen = $pos + \strlen($s[0]) - 1;
                    $sClose = $this->closing($body, $sOpen) ?? $sOpen;
                    $answer['scoring'] = substr($body, $sOpen + 1, $sClose - $sOpen - 1);
                    $pos = $sClose + 1;
                }
                $answers[] = $answer;
            }
        } elseif (preg_match('/\\\\AMCOpen\s*\{/', $body, $o, \PREG_OFFSET_CAPTURE)
            && null !== ($optionsEnd = $this->closing($body, $o[0][1] + \strlen($o[0][0]) - 1))
            && preg_match('/\G\s*\{/', $body, $a, 0, $optionsEnd + 1)) {
            $statementEnd = $o[0][1];
            // Options entre accolades équilibrées (lineheight={0.7cm}) ; lines, lineheight et dots passent
            // tels quels : AmcTxtImporter les lit comme ceux d'AMC-TXT. Sans lines : une ligne, comme AMC.
            $optionText = substr($body, $o[0][1] + \strlen($o[0][0]), $optionsEnd - $o[0][1] - \strlen($o[0][0]));
            $lines = preg_match('/(?:^|[,\s])lines\s*=\s*(\d+)/', $optionText, $l) ? (int) $l[1] : 1;
            $options = '<lines='.$lines;
            foreach (['lineheight', 'dots'] as $name) {
                if (preg_match('/'.$name.'\s*=\s*(\{[^}]*\}|[^,]+)/', $optionText, $v)) {
                    $options .= ','.$name.'='.trim($v[1], " \t\n{}");
                }
            }
            $options .= '>';
            $open = $optionsEnd + 1 + \strlen($a[0]) - 1;
            $close = $this->closing($body, $open) ?? \strlen($body);
            preg_match_all('/\\\\(?:scoring|bareme)\s*\{\s*([\d.]+)\s*\}/', substr($body, $open, $close - $open), $values);
            foreach ($values[1] as $value) {
                $answers[] = ['ok' => false, 'text' => '', 'at' => $start, 'scoring' => $value];
            }
        } elseif (str_contains($body, '\\AMCnumericChoices')) {
            $statementEnd = (int) strpos($body, '\\AMCnumericChoices');
            $options = '<lines=2>';
            $notes[] = ['line' => $line, 'message' => 'réponse numérique codée (\\AMCnumericChoices) : reprise comme une réponse rédigée sur 2 lignes.'];
        }

        // Énoncé : avant les réponses, sans le barème de la question
        $statement = substr($body, 0, $statementEnd);
        $pieces = preg_split('/\\\\(?:bareme|scoring)\s*\{/', $statement) ?: [$statement];
        $statement = array_shift($pieces);
        foreach ($pieces as $piece) {
            $close = $this->closing('{'.$piece, 0);
            if (null === $close) {
                $statement .= $piece;
                continue;
            }
            $scoring = '' === $scoring ? trim(substr($piece, 0, $close - 1)) : $scoring;
            // Le texte retiré garde ses fins de ligne : les lignes suivantes restent à leur place
            $statement .= str_repeat("\n", substr_count(substr($piece, 0, $close), "\n")).substr($piece, $close);
        }
        if (str_contains($statement, '\\QuestionIndicative')) {
            $statement = str_replace('\\QuestionIndicative', '', $statement);
            $notes[] = ['line' => $line, 'message' => 'question indicative (\\QuestionIndicative) : Tickly la compte dans la note. Mettez-la à 0 point si besoin.'];
        }

        $scoring = (string) preg_replace('/\s+/', '', $scoring);
        $out = $this->lines(($multiple ? '**' : '*').$options.('' !== $scoring ? '{'.$scoring.'}' : '').' ', $statement, $this->line($source, $start), $line);
        foreach ($answers as $answer) {
            if (str_starts_with($options, '<lines=')) {
                $out[] = ['-{'.$answer['scoring'].'}', $line];
                continue;
            }
            $answerScoring = (string) preg_replace('/\s+/', '', $answer['scoring']);
            array_push($out, ...$this->lines(($answer['ok'] ? '+' : '-').('' !== $answerScoring ? '{'.$answerScoring.'}' : '').' ', $answer['text'], $this->line($source, $answer['at']), $this->line($source, $answer['at'])));
        }

        return $out;
    }

    /**
     * Un texte LaTeX en lignes AMC-TXT : la première après le préfixe (« * », « + »…), les suivantes
     * précédées de « {} », groupe vide qui empêche AMC-TXT d'y lire une question ou une réponse.
     * Une ligne vide (paragraphe) devient \par ; un bloc verbatim est recopié entre [verbatim] et [/verbatim].
     *
     * @return list<array{string, int}>
     */
    private function lines(string $prefix, string $text, int $firstLine, int $headLine): array
    {
        $out = [[rtrim($prefix), $headLine]];
        $verbatim = false;
        $pendingBreak = false;
        foreach (explode("\n", $text) as $i => $raw) {
            $at = $firstLine + $i;
            if ($verbatim) {
                if (preg_match('/^(.*?)\\\\end\{verbatim\}(.*)$/', $raw, $m)) {
                    if ('' !== rtrim($m[1])) {
                        $out[] = [rtrim($m[1]), $at];
                    }
                    $out[] = ['[/verbatim]', $at];
                    $verbatim = false;
                    $raw = $m[2];
                } else {
                    $out[] = [rtrim($raw), $at];
                    continue;
                }
            }
            if (preg_match('/^(.*?)\\\\begin\{verbatim\}(.*)$/', $raw, $m)) {
                $this->text($out, $m[1], $at, $prefix, $pendingBreak);
                $out[] = ['[verbatim]', $at];
                $verbatim = true;
                if ('' !== trim($m[2])) {
                    $out[] = [rtrim($m[2]), $at];
                }
                continue;
            }
            $this->text($out, $raw, $at, $prefix, $pendingBreak);
        }

        return $out;
    }

    /** @param list<array{string, int}> $out */
    private function text(array &$out, string $raw, int $at, string $prefix, bool &$pendingBreak): void
    {
        $line = trim($raw);
        if ('' === $line) {
            $pendingBreak = true;

            return;
        }
        $head = 1 === \count($out) && rtrim($prefix) === $out[0][0];
        $last = array_pop($out) ?? ['', $at];
        if ($head) {
            $out[] = [$prefix.$line, $last[1]];
        } else {
            if ($pendingBreak && !\in_array($last[0], ['[verbatim]', '[/verbatim]'], true)) {
                $last[0] .= ' \\par';
            }
            $out[] = $last;
            $out[] = ['{}'.$line, $at];
        }
        $pendingBreak = false;
    }

    /** Commentaires LaTeX (« % … ») retirés ; les fins de ligne restent : les numéros de ligne ne bougent pas. */
    private function withoutComments(string $text): string
    {
        return (string) preg_replace_callback(
            '/\\\\begin\{verbatim\}.*?\\\\end\{verbatim\}|\\\\\\\\|\\\\%|%[^\n]*/s',
            static fn (array $m): string => str_starts_with($m[0], '%') ? '' : $m[0],
            $text,
        );
    }

    /** Position de l'accolade qui ferme celle ouverte en $open (accolades échappées ignorées), ou null. */
    private function closing(string $text, int $open): ?int
    {
        $depth = 0;
        $length = \strlen($text);
        for ($i = $open; $i < $length; ++$i) {
            $char = $text[$i];
            if ('\\' === $char) {
                ++$i;
                continue;
            }
            if ('{' === $char) {
                ++$depth;
            } elseif ('}' === $char && 0 === --$depth) {
                return $i;
            }
        }

        return null;
    }

    /** Ligne (à partir de 1) d'une position du texte. */
    private function line(string $text, int $offset): int
    {
        return substr_count($text, "\n", 0, min($offset, \strlen($text))) + 1;
    }
}
