<?php

declare(strict_types=1);

namespace App\Format;

use App\Entity\ExamSettings;
use App\Exam\AnswerLines;
use App\Grading\Rules\QuestionRules;
use App\Grading\Rules\QuestionScorer;
use App\Grading\Rules\RuleException;

/**
 * Lit un sujet au format AMC-TXT d'Auto Multiple Choice, pour l'imprimer comme AMC l'aurait fait.
 *
 *   Title: …            réglages « Clé: valeur » (liste : OPTIONS) ; ceux qui ont un équivalent sont repris
 *                       (ImportResult::$settings), les autres signalés
 *   # …                 commentaire
 *   *( Titre / *)       groupe de questions → section ; options [shuffle=false] → questions dans l'ordre ;
 *                       texte qui suit le titre sur la ligne (« \textbf{Partie 1} — Consigne ») → consigne ;
 *                       texte sur les lignes suivantes, avant la première question (cas pratique) →
 *                       texte commun suivi de questions rattachées
 *   [== Titre ==]       titre → section
 *   * Énoncé            question à une réponse ; ** : plusieurs réponses
 *   *[ordered]{b=2}     options et barème après les étoiles ; ordered → réponses dans l'ordre
 *   *<lines=4> Énoncé   question ouverte
 *   + juste / - fausse  réponses, éventuellement précédées de [..] et {..}
 *   DefaultScoringS: …  barèmes par défaut, repris comme barèmes de l'épreuve
 *
 * Les textes sont traduits par LatexText (gras, italique, code, formules ; la mise en page LaTeX est
 * retirée et signalée). Les barèmes (question, réponse, défaut) sont repris tels quels ; les points
 * d'une question sont ceux d'une copie parfaite d'après son barème, comme dans AMC.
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

    /** Réglages d'AMC-TXT (insensibles à la casse), reconnus où qu'ils soient dans le fichier. */
    private const OPTIONS = [
        'Title', 'Presentation', 'Code', 'Lang', 'Font', 'BoxColor', 'PaperSize', 'AnswerSheetTitle', 'AnswerSheetPresentation',
        'AnswerSheetColumns', 'CompleteMulti', 'SeparateAnswerSheet', 'AutoMarks', 'DefaultScoringM', 'DefaultScoringS',
        'L-Question', 'L-None', 'L-Name', 'L-Student', 'LaTeX', 'LaTeX-Preambule', 'LaTeX-BeginDocument', 'LaTeX-BeginCopy',
        'LaTeX-EndCopy', 'PDF-BeginCopy', 'PDF-EndCopy', 'LaTeXEngine', 'xltxtra', 'ShuffleQuestions', 'Columns', 'QuestionBlocks',
        'Arabic', 'ArabicFont', 'Disable', 'ManualDuplex', 'SingleSided', 'L-OpenText', 'L-OpenReserved', 'CodeDigitsDirection',
        'PackageOptions', 'NameFieldWidth', 'NameFieldLines', 'NameFieldLinespace', 'TitleWidth', 'Pages', 'RandomSeed',
        'PreAssociation', 'PreAssociationKey', 'PreAssociationName',
    ];

    /** Réglages sans objet dans Tickly (moteur LaTeX, police, recto verso…) : ni repris ni signalés. */
    private const SILENT = ['lang', 'font', 'latex', 'latexengine', 'xltxtra', 'manualduplex', 'singlesided', 'randomseed', 'completemulti', 'boxcolor', 'arabicfont'];

    /** Options de question et de groupe reprises ou sans objet (identifiant, disposition des réponses). */
    private const QUESTION_OPTIONS = ['ordered', 'lines', 'id', 'name', 'columns', 'horiz', 'lineheight', 'dots'];
    private const GROUP_OPTIONS = ['group', 'shuffle', 'columns', 'needspace'];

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
        $verbatim = [];
        $lines = [];
        $notes = [];
        $group = null;
        $n = 0;
        /** @var array<string, array{name: string, value: string, line: int}> $options réglages lus, par nom en minuscules */
        $options = [];
        $follow = null; // réglage prolongé par les lignes suivantes
        $optionPattern = '/^\s*('.implode('|', array_map(static fn (string $o): string => preg_quote($o, '/'), self::OPTIONS)).')\s*:\s*(.*)$/i';
        $layout = ['columns' => 0];
        $unsupported = [];
        $sectionsInOrder = 0;
        $topLevelQuestions = 0;
        $latex = new LatexText();

        foreach (preg_split('/\R/u', $text) ?: [] as $raw) {
            $line = rtrim($raw);
            ++$n;

            if ($inVerbatim) {
                if (str_starts_with(trim($line), '[/verbatim]')) {
                    $inVerbatim = false;
                    // Bloc de code : traduit par LatexText en bloc ``` de Tickly
                    if (null !== $question && [] !== $verbatim) {
                        $this->append($items, $question, $lastAnswer, "\\begin{verbatim}\n".implode("\n", $verbatim)."\n\\end{verbatim}");
                    }
                    $verbatim = [];
                } else {
                    $verbatim[] = $line;
                }
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match($optionPattern, $line, $m)) {
                $key = strtolower($m[1]);
                $options[$key] = ['name' => $m[1], 'value' => trim($m[2]), 'line' => $n];
                $follow = $key;
                if ('defaultscorings' === $key || 'defaultscoringm' === $key) {
                    $defaults['defaultscorings' === $key ? 'single' : 'multiple'] = trim($m[2]);
                }
                if ('latex-begindocument' === $key && str_contains($m[2], '\\scoring{')) {
                    $globalScoring = true;
                }
                $question = $lastAnswer = null;
                continue;
            }
            $dropped['images'] += (int) preg_match_all(self::IMAGE, $line);
            if (str_starts_with(trim($line), '[verbatim]')) {
                $inVerbatim = true;
                ++$dropped['verbatim'];
                continue;
            }

            if (preg_match('/^\*\((?:\[([^\]]*)\])?\s*(.*)$/u', $line, $m)) {
                $groupOptions = $this->options($m[1]);
                foreach (array_diff(array_keys($groupOptions), self::GROUP_OPTIONS) as $name) {
                    $unsupported[$name.' (groupe)'] = ($unsupported[$name.' (groupe)'] ?? 0) + 1;
                }
                $layout['columns'] += isset($groupOptions['columns']) ? 1 : 0;
                $items[] = ['k' => 'sec', 'raw' => $m[2], 'follow' => [], 'shuffle' => isset($groupOptions['shuffle']) ? $this->bool($groupOptions['shuffle']) : null];
                $lines[] = $n;
                $group = array_key_last($items);
                $question = $lastAnswer = $follow = null;
                $inHeader = false;
            } elseif (preg_match('/^\*\)\s*(.*)$/u', $line, $m)) {
                // Texte après « *) » (pied de groupe) : la mise en page est retirée, un texte est signalé
                if ('' !== $this->text($m[1], $latex)) {
                    $notes[] = ['line' => $n, 'message' => \sprintf('texte après la fin du groupe, non repris : « %s ».', $this->excerpt(trim($m[1])))];
                }
                $question = $lastAnswer = $group = $follow = null;
            } elseif (preg_match('/^\[==\s*(.*?)\s*==\]\s*$/u', $line, $m)) {
                $items[] = ['k' => 'sec', 'raw' => $m[1], 'follow' => [], 'shuffle' => null];
                $lines[] = $n;
                $question = $lastAnswer = $group = $follow = null;
                $inHeader = false;
            } elseif (preg_match('/^(\*\*?)(?:<([^>]*)>)?(?:\[([^\]]*)\])?(?:<([^>]*)>)?(?:\{([^}]*)\})?\s*(.*)$/u', $line, $m)) {
                $inHeader = false;
                $follow = null;
                $questionOptions = $this->options($m[3]);
                foreach (array_diff(array_keys($questionOptions), self::QUESTION_OPTIONS) as $name) {
                    $unsupported[$name] = ($unsupported[$name] ?? 0) + 1;
                }
                $layout['columns'] += isset($questionOptions['columns']) || isset($questionOptions['horiz']) ? 1 : 0;
                $open = $this->openOptions($m[2].','.$m[4]);
                $multiple = '**' === $m[1];
                $topLevelQuestions += null === $group ? 1 : 0;
                $items[] = [
                    'k' => 'q',
                    'ty' => null !== $open ? 'o' : ($multiple ? 'm' : 'u'),
                    'p' => $this->scoring($m[5]) ?? 1.0,
                    'e' => $m[6],
                    // Question d'un groupe ouvert par un cas pratique : rattachée à son texte
                    'g' => null !== $group && [] !== $items[$group]['follow'],
                    'a' => [],
                    'l' => $open['l'] ?? 5,
                    's' => trim($m[5]),
                ] + (isset($questionOptions['ordered']) && $this->bool($questionOptions['ordered']) ? ['o' => true] : [])
                    + (null !== $open ? ['lh' => $open['lh']] + (isset($open['d']) ? ['d' => $open['d']] : []) : []);
                if (isset($open['note'])) {
                    $notes[] = ['line' => $n, 'message' => $open['note']];
                }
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
                $answer = trim($m[3]);
                foreach ($items[$question]['a'] as $previous) {
                    if (mb_strtolower($previous['t']) === mb_strtolower($answer) && '' !== $answer) {
                        $notes[] = ['line' => $n, 'message' => \sprintf('la réponse « %s » est écrite deux fois dans la même question.', $this->excerpt($this->text($answer)))];
                        break;
                    }
                }
                $items[$question]['a'][] = ['t' => $answer, 'ok' => '+' === $m[1]] + ('' !== trim($m[2]) ? ['s' => trim($m[2])] : []);
                $lastAnswer = array_key_last($items[$question]['a']);
            } elseif (null !== $follow && '' !== trim($line)) {
                // Suite d'un réglage sur plusieurs lignes (Presentation…)
                $options[$follow]['value'] .= "\n".$line;
            } elseif ($inHeader && preg_match(self::HEADER, $line)) {
                continue;
            } elseif (null !== $question && '' !== trim($line)) {
                $this->append($items, $question, $lastAnswer, $line);
            } elseif (null !== $group && '' !== trim($line)) {
                // Texte d'un groupe avant sa première question (cas pratique) : la section devient un texte commun
                $items[$group]['follow'][] = $line;
            } elseif ('' !== trim($line) && (!$inHeader || preg_match('/^[+-]/', $line))) {
                $notes[] = ['line' => $n, 'message' => preg_match('/^[+-]/', $line)
                    ? 'réponse placée avant toute question : elle n\'est pas reprise.'
                    : \sprintf('texte hors d\'une question, non repris : « %s ».', $this->excerpt(trim($line)))];
            }
        }

        // Textes traduits (LaTeX, balises AMC), une fois chaque élément lu en entier
        foreach ($items as $i => $item) {
            if ('q' === $item['k']) {
                $items[$i]['e'] = $this->text($item['e'], $latex);
                foreach ($item['a'] as $a => $answer) {
                    $items[$i]['a'][$a]['t'] = $this->text($answer['t'], $latex);
                }
                continue;
            }
            $items[$i] = $this->section($item, $options, $latex);
            $sectionsInOrder += true === ($items[$i]['o'] ?? false) ? 1 : 0;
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
            $warnings[] = 'Les blocs [verbatim] sont repris comme des blocs de code.';
        }
        $dropped['images'] += $latex->images();

        // Réglages de l'épreuve
        $settings = [];
        $header = static fn (string $key): ?string => $options[$key]['value'] ?? null;
        $shuffle = null !== $header('shufflequestions') ? $this->bool((string) $header('shufflequestions')) : null;
        $groupShuffles = array_filter(array_column(array_filter($items, static fn (array $i): bool => 'sec' === $i['k'] || 'grp' === $i['k']), 'shuffle'), static fn (?bool $b): bool => null !== $b);
        if (null !== $shuffle || [] !== $groupShuffles) {
            // AMC : chaque groupe suit son option shuffle, sinon ShuffleQuestions (oui par défaut)
            $shuffled = [] !== array_filter($items, static fn (array $i): bool => 'sec' === $i['k'] && !isset($i['o']))
                || ($topLevelQuestions > 0 && false !== $shuffle);
            $settings['shuffleQuestions'] = $shuffled;
            if ($shuffled && false === $shuffle && $topLevelQuestions > 0) {
                $warnings[] = 'ShuffleQuestions: 0 : les questions hors groupe seront mélangées, comme celles des groupes [shuffle=true]. Placez-les dans une section dont les questions restent dans l\'ordre.';
            }
        }
        if (null !== $header('separateanswersheet')) {
            $settings['answerSheet'] = $this->bool((string) $header('separateanswersheet')) ? 'separate' : 'inline';
        }
        if (null !== $header('code')) {
            $digits = (int) $header('code');
            if ($digits >= ExamSettings::MIN_ID_DIGITS && $digits <= ExamSettings::MAX_ID_DIGITS) {
                $settings['idDigits'] = $digits;
            } else {
                $warnings[] = \sprintf('Code: %s : le numéro d\'élève de Tickly compte de %d à %d chiffres, réglez-le à l\'étape Mise en page et barème.', $header('code'), ExamSettings::MIN_ID_DIGITS, ExamSettings::MAX_ID_DIGITS);
            }
        }
        foreach ($items as $i => $item) {
            unset($items[$i]['shuffle']);
        }

        // Présentation : imprimée en tête du sujet, comme dans AMC
        $presentation = $this->text((string) $header('presentation'), $latex);
        if ('' !== $presentation && $number > 0) {
            array_unshift($items, ['k' => 'sec', 't' => '', 'x' => $presentation]);
            array_unshift($lines, $options['presentation']['line']);
        }

        if (\in_array(true, array_map(static fn (array $i): bool => 'q' === $i['k'] && 'm' === $i['ty'], $items), true) && '0' !== trim((string) ($header('completemulti') ?? '1'))) {
            $warnings[] = 'AMC ajoute une case « Aucune de ces réponses n\'est correcte » aux questions à plusieurs réponses (CompleteMulti) : Tickly ne l\'ajoute pas. Écrivez-la comme une réponse si besoin.';
        }
        if ($layout['columns'] > 0) {
            $warnings[] = 'Disposition des réponses (columns, horiz) : Tickly la choisit lui-même d\'après la longueur des réponses.';
        }
        if ([] !== $unsupported) {
            ksort($unsupported);
            $warnings[] = 'Options AMC non reprises : '.implode(', ', array_map(static fn (string $name, int $count): string => \sprintf('%s (%d)', $name, $count), array_keys($unsupported), $unsupported)).'.';
        }
        $ignored = array_filter($options, static fn (array $o, string $key): bool => !\in_array($key, [...self::SILENT, 'shufflequestions', 'separateanswersheet', 'code', 'presentation', 'defaultscorings', 'defaultscoringm'], true)
            && !('papersize' === $key && 'A4' === strtoupper(trim($o['value']))), \ARRAY_FILTER_USE_BOTH);
        if ([] !== $ignored) {
            $warnings[] = 'Réglages AMC sans équivalent, non repris : '.implode(', ', array_column($ignored, 'name')).'.';
        }
        $layoutCommands = $latex->ignored();
        if (isset($layoutCommands['\\rule'])) {
            $warnings[] = \sprintf('%d trait%s (\\rule) non repris : pour laisser l\'élève écrire, ajoutez une question à réponse rédigée.', $layoutCommands['\\rule'], $layoutCommands['\\rule'] > 1 ? 's' : '');
            unset($layoutCommands['\\rule']);
        }
        if ([] !== $layoutCommands) {
            $warnings[] = 'Mise en page LaTeX retirée (Tickly met la copie en page lui-même) : '.self::counts($layoutCommands).'.';
        }
        if ([] !== $latex->unknown()) {
            $warnings[] = 'Commandes LaTeX inconnues, retirées (leur texte est gardé) : '.self::counts($latex->unknown()).'. Relisez les énoncés concernés.';
        }

        usort($notes, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return new ImportResult($items, $warnings, $defaults, $lines, $notes, $settings);
    }

    /** @param array<string, int> $counts */
    private static function counts(array $counts): string
    {
        arsort($counts);

        return implode(', ', array_map(static fn (string $name, int $count): string => $count > 1 ? \sprintf('%s (%d)', $name, $count) : $name, array_keys($counts), $counts));
    }

    /**
     * Section tirée d'un groupe *( … : titre, consigne, ordre ; texte commun pour un cas pratique.
     *
     * @param array<string, mixed>                                         $item
     * @param array<string, array{name: string, value: string, line: int}> $options
     *
     * @return array<string, mixed>
     */
    private function section(array $item, array $options, LatexText $latex): array
    {
        $raw = trim((string) $item['raw']);
        // « \textbf{Partie 1} — Consigne » ou « [*Partie 1*] Consigne » : le gras est le titre, la suite la consigne
        $title = $this->text($raw, $latex);
        $intro = '';
        if (preg_match('/^(?:\\\\textbf\s*(\{(?:[^{}]|(?1))*\})|\[\*(.+?)\*\])\s*(.*)$/su', $raw, $m) && '' !== trim($m[3])) {
            $title = $this->text('' !== $m[1] ? substr($m[1], 1, -1) : $m[2], $latex);
            $intro = (string) preg_replace('/^[\s—–:·-]+/u', '', $this->text($m[3], $latex));
        }
        // Titre entièrement en gras : le titre d'une section l'est déjà
        $title = (string) preg_replace('/^\*\*(?!.*\*\*.+\*\*)(.+)\*\*$/su', '$1', $title);
        /** @var list<string> $follow */
        $follow = $item['follow'];
        if ([] !== $follow) {
            // Cas pratique : texte commun, ligne par ligne, et questions rattachées
            $body = array_filter(array_map(fn (string $line): string => $this->text($line, $latex), $follow), static fn (string $l): bool => '' !== $l);

            return ['k' => 'grp', 't' => $title, 'x' => implode("\n", '' !== $intro ? [$intro, ...$body] : $body), 'shuffle' => $item['shuffle']];
        }
        $shuffle = $item['shuffle'] ?? (isset($options['shufflequestions']) ? $this->bool($options['shufflequestions']['value']) : true);

        return ['k' => 'sec', 't' => $title] + ('' !== $intro ? ['x' => $intro] : []) + ($shuffle ? [] : ['o' => true]) + ['shuffle' => $item['shuffle']];
    }

    /**
     * Options AMC « a=1,b,c=x » → [a => 1, b => '1', c => x].
     *
     * @return array<string, string>
     */
    private function options(?string $text): array
    {
        $options = [];
        foreach (preg_split('/,+/', (string) $text, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $option) {
            $parts = explode('=', $option, 2);
            $options[strtolower(trim($parts[0]))] = trim($parts[1] ?? '1');
        }
        unset($options['']);

        return $options;
    }

    /** Valeur booléenne d'AMC : no, false et 0 valent non. */
    private function bool(string $value): bool
    {
        return !preg_match('/^\s*(no|false|0)?\s*$/i', $value);
    }

    /** Texte d'AMC-TXT (LaTeX et balises) → texte de Tickly ; images retirées (comptées à la lecture). */
    private function text(string $raw, ?LatexText $latex = null): string
    {
        return ($latex ?? new LatexText())->convert((string) preg_replace(self::IMAGE, '', $raw));
    }

    /**
     * Ajoute une ligne à l'énoncé ou à la dernière réponse, sans la traduire : le texte entier l'est à la fin.
     *
     * @param list<array<string, mixed>> $items
     */
    private function append(array &$items, int $question, ?int $lastAnswer, string $line): void
    {
        if ('' === trim($line)) {
            return;
        }
        if (null !== $lastAnswer) {
            $items[$question]['a'][$lastAnswer]['t'] .= "\n".$line;
        } else {
            $items[$question]['e'] = '' === $items[$question]['e'] ? $line : $items[$question]['e']."\n".$line;
        }
    }

    private function excerpt(string $text): string
    {
        return mb_strlen($text) > 60 ? rtrim(mb_substr($text, 0, 59)).'…' : $text;
    }

    /**
     * Lignes de réponse d'une question ouverte (<lines=4,lineheight=0.5cm,dots=false>), ou null si ce n'en est pas une.
     * Hauteur absente : 1 cm, comme AMC. Hauteur illisible (1em…) : celle d'AMC aussi, avec un message.
     *
     * @return array{l: int, lh: float, d?: bool, note?: string}|null
     */
    private function openOptions(string $options): ?array
    {
        if (!preg_match('/(?:^|[,\s])lines\s*=\s*(\d+)/', $options, $m)) {
            return null;
        }
        $open = ['l' => max(1, min(AnswerLines::MAX_COUNT, (int) $m[1])), 'lh' => AnswerLines::AMC_HEIGHT];
        if (preg_match('/lineheight\s*=\s*([^,]+)/', $options, $h)) {
            $height = AnswerLines::millimetres(trim($h[1], " \t{}"));
            if (null === $height) {
                $open['note'] = \sprintf('hauteur de ligne « %s » non reprise (unité inconnue) : 1 cm, comme dans AMC.', trim($h[1]));
            } else {
                $open['lh'] = AnswerLines::clampHeight($height);
            }
        }
        if (preg_match('/dots\s*=\s*(\w+)/', $options, $d)) {
            $open['d'] = $this->bool($d[1]);
        }

        return $open;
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
}
