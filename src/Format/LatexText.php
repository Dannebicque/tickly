<?php

declare(strict_types=1);

namespace App\Format;

/**
 * Traduit le texte d'un sujet écrit en LaTeX (AMC-TXT avec « LaTeX: 1 », le plus souvent)
 * dans la mise en forme de Tickly (App\Exam\RichText) : **gras**, *italique*, `code`, formules $…$,
 * sauts de ligne.
 *
 * Rien n'est exécuté : seul un sous-ensemble connu est traduit. La mise en page (espaces, tailles,
 * polices, sauts de page, traits) n'a pas d'équivalent dans la copie de Tickly, qui la règle
 * elle-même : elle est retirée et comptée (ignored()). Une commande inconnue est retirée, son texte
 * gardé, et comptée à part (unknown()), pour un avertissement visible après l'import.
 *
 * Les balises d'AMC-TXT sont lues aussi : [*gras*], [_italique_], [|code|], [/souligné/] (texte seul), [[formule]].
 */
final class LatexText
{
    /** Commandes à un argument qui mettent en forme leur texte. */
    private const STYLED = [
        'textbf' => 'b', 'mathbf' => 'b',
        'textit' => 'i', 'emph' => 'i', 'textsl' => 'i',
        'texttt' => 'code', 'path' => 'code',
    ];

    /** Commandes à un argument dont seul le texte est gardé (pas d'équivalent, sans perte de sens). */
    private const PLAIN = ['textrm', 'textsf', 'textup', 'textmd', 'textnormal', 'textsc', 'underline', 'uline', 'mbox', 'hbox', 'text', 'url', 'nolinkurl'];

    /** Déclarations de style valables jusqu'à la fin du groupe { … }. */
    private const DECLARATIONS = ['bf' => 'b', 'bfseries' => 'b', 'it' => 'i', 'itshape' => 'i', 'em' => 'i', 'sl' => 'i', 'slshape' => 'i'];

    /** Commandes sans argument → caractère. */
    private const CHARS = [
        'textasciitilde' => '~', 'textbackslash' => '\\', 'textasciicircum' => '^', 'textless' => '<', 'textgreater' => '>',
        'textbar' => '|', 'textunderscore' => '_', 'textbullet' => '•', 'textdegree' => '°', 'degre' => '°', 'degres' => '°',
        'euro' => '€', 'texteuro' => '€', 'og' => "«\u{a0}", 'fg' => "\u{a0}»", 'guillemotleft' => '«', 'guillemotright' => '»',
        'ldots' => '…', 'dots' => '…', 'textellipsis' => '…', 'S' => '§', 'P' => '¶', 'copyright' => '©', 'textcopyright' => '©',
        'textregistered' => '®', 'texttrademark' => '™', 'oe' => 'œ', 'OE' => 'Œ', 'ae' => 'æ', 'AE' => 'Æ', 'ss' => 'ß',
        'textquoteleft' => '‘', 'textquoteright' => '’', 'textquotedblleft' => '“', 'textquotedblright' => '”',
        'textendash' => '–', 'textemdash' => '—', 'textperiodcentered' => '·', 'textdollar' => '\\$',
        'quad' => ' ', 'qquad' => ' ', 'enspace' => ' ', 'thinspace' => "\u{202f}", 'nobreakspace' => "\u{a0}",
        'LaTeX' => 'LaTeX', 'TeX' => 'TeX', 'item' => "\x03• ",
    ];

    /** Caractères échappés : \& → &. Le dollar reste échappé (\$), comme dans Tickly. */
    private const ESCAPED = ['&' => '&', '%' => '%', '#' => '#', '_' => '_', '{' => '{', '}' => '}', '$' => '\\$', ' ' => ' ', ',' => "\u{202f}", ';' => ' ', ':' => ' ', '!' => '', '-' => '', '/' => '', '@' => ''];

    /** Accents : \'e, \`{a}, \^o, \"i, \c c, \~n. */
    private const ACCENTS = [
        '\'' => ['e' => 'é', 'E' => 'É', 'a' => 'á', 'i' => 'í', 'o' => 'ó', 'u' => 'ú', 'y' => 'ý'],
        '`' => ['e' => 'è', 'E' => 'È', 'a' => 'à', 'A' => 'À', 'u' => 'ù', 'U' => 'Ù', 'i' => 'ì', 'o' => 'ò'],
        '^' => ['e' => 'ê', 'E' => 'Ê', 'a' => 'â', 'A' => 'Â', 'i' => 'î', 'I' => 'Î', 'o' => 'ô', 'O' => 'Ô', 'u' => 'û', 'U' => 'Û'],
        '"' => ['e' => 'ë', 'E' => 'Ë', 'i' => 'ï', 'I' => 'Ï', 'u' => 'ü', 'U' => 'Ü', 'o' => 'ö', 'O' => 'Ö', 'a' => 'ä', 'A' => 'Ä', 'y' => 'ÿ'],
        'c' => ['c' => 'ç', 'C' => 'Ç'],
        '~' => ['n' => 'ñ', 'N' => 'Ñ', 'a' => 'ã', 'o' => 'õ'],
    ];

    /** Sauts de ligne. */
    private const BREAKS = ['par', 'newline', 'linebreak', 'cr'];

    /**
     * Mise en page retirée (sans équivalent dans la copie de Tickly), avec le nombre d'arguments { } à sauter.
     * Les arguments optionnels [ … ] et l'étoile sont sautés aussi.
     */
    private const LAYOUT = [
        'vspace' => 1, 'hspace' => 1, 'vskip' => 0, 'hskip' => 0, 'vfill' => 0, 'hfill' => 0, 'noindent' => 0, 'indent' => 0,
        'newpage' => 0, 'clearpage' => 0, 'cleardoublepage' => 0, 'pagebreak' => 0, 'nopagebreak' => 0,
        'smallskip' => 0, 'medskip' => 0, 'bigskip' => 0, 'centering' => 0, 'raggedright' => 0, 'raggedleft' => 0,
        'tiny' => 0, 'scriptsize' => 0, 'footnotesize' => 0, 'small' => 0, 'normalsize' => 0, 'large' => 0, 'Large' => 0,
        'LARGE' => 0, 'huge' => 0, 'Huge' => 0, 'sffamily' => 0, 'rmfamily' => 0, 'ttfamily' => 0, 'normalfont' => 0,
        'upshape' => 0, 'mdseries' => 0, 'sf' => 0, 'rm' => 0, 'tt' => 0, 'rule' => 2, 'hrule' => 0, 'hline' => 0, 'hrulefill' => 0,
        'dotfill' => 0, 'needspace' => 1, 'setlength' => 2, 'addtolength' => 2, 'color' => 1, 'label' => 1,
        'AMCopenOpts' => 1, 'AMCBoxedAnswers' => 0, 'linewidth' => 0, 'textwidth' => 0, 'leavevmode' => 0, 'strut' => 0,
        'selectfont' => 0, 'fontsize' => 2, 'phantom' => 1, 'hphantom' => 1, 'vphantom' => 1,
    ];

    /** Environnements dont seul le contenu est gardé. */
    private const WRAPPERS = ['center', 'flushleft', 'flushright', 'quote', 'quotation', 'minipage', 'small', 'footnotesize', 'large', 'itemize', 'enumerate', 'description', 'multicols'];

    private string $source = '';
    private int $pos = 0;
    /** @var array<string, int> */
    private array $ignored = [];
    /** @var array<string, int> */
    private array $unknown = [];
    private int $images = 0;

    /** Traduit un texte : le résultat s'écrit dans l'éditeur de Tickly. */
    public function convert(string $latex): string
    {
        $this->source = $latex;
        $this->pos = 0;
        $out = $this->sequence(null);

        // Espaces : une fin de ligne LaTeX vaut un espace, une ligne vide un saut de ligne
        $out = str_replace("\r", '', $out);
        $out = (string) preg_replace('/[ \t]*\n[ \t]*\n\s*/u', "\x02", $out);
        $out = (string) preg_replace('/[ \t]*\n[ \t]*/u', ' ', $out);
        $out = str_replace("\x03", "\n", $out);
        $out = (string) preg_replace('/[ \t]*\x02+[ \t]*/u', "\n", $out);
        $out = (string) preg_replace('/ {2,}/u', ' ', $out);
        $out = (string) preg_replace('/[ \t]*\n[ \t\n]*/u', "\n", $out);

        return str_replace(["\x04", "\x05"], [' ', "\n"], trim($out, " \t\n"));
    }

    /** @return array<string, int> mise en page retirée : commande (\vspace…) → nombre */
    public function ignored(): array
    {
        return $this->ignored;
    }

    /** @return array<string, int> commandes inconnues retirées (texte gardé) → nombre */
    public function unknown(): array
    {
        return $this->unknown;
    }

    /** Images \includegraphics retirées. */
    public function images(): int
    {
        return $this->images;
    }

    /** Lit jusqu'à la fin ou jusqu'au caractère fermant (« } », « ] »…). */
    private function sequence(?string $until): string
    {
        $out = '';
        $length = \strlen($this->source);
        while ($this->pos < $length) {
            $char = $this->source[$this->pos];
            if (null !== $until && $char === $until) {
                ++$this->pos;

                return $out;
            }
            $out .= $this->atom();
        }

        return $out;
    }

    private function atom(): string
    {
        $rest = substr($this->source, $this->pos, 3);
        $char = $this->source[$this->pos];

        // Balises d'AMC-TXT
        if (str_starts_with($rest, '[[') && false !== ($end = strpos($this->source, ']]', $this->pos + 2))) {
            return $this->mathFrom($this->pos + 2, $end, 2);
        }
        // [/souligné/] : pas de soulignement dans Tickly, le texte est gardé
        foreach (['[*' => ['*]', 'b'], '[_' => ['_]', 'i'], '[|' => ['|]', 'code'], '[/' => ['/]', '']] as $open => [$close, $style]) {
            if (str_starts_with($rest, $open) && false !== ($end = strpos($this->source, $close, $this->pos + 2))) {
                $inner = substr($this->source, $this->pos + 2, $end - $this->pos - 2);
                $this->pos = $end + 2;

                return match ($style) {
                    'code' => $this->code($inner),
                    '' => $this->sub($inner),
                    default => $this->styled($this->sub($inner), $style),
                };
            }
        }

        return match (true) {
            '\\' === $char => $this->command(),
            '$' === $char => $this->dollarMath(),
            '{' === $char => $this->group(),
            '}' === $char => $this->skip(1),
            '%' === $char => $this->comment(),
            '~' === $char => $this->skip(1, "\u{a0}"),
            '`' === $char => str_starts_with($rest, '``') ? $this->skip(2, '“') : $this->skip(1, '‘'),
            '\'' === $char && str_starts_with($rest, '\'\'') => $this->skip(2, '”'),
            '-' === $char && str_starts_with($rest, '---') => $this->skip(3, '—'),
            '-' === $char && str_starts_with($rest, '--') => $this->skip(2, '–'),
            // Un astérisque qui pourrait ouvrir ou fermer une mise en forme est échappé ; 2*3 reste tel quel
            '*' === $char => $this->skip(1, preg_match('/[\p{L}\p{N}]\*[\p{L}\p{N}]/u', substr($this->source, max(0, $this->pos - 1), 3)) ? '*' : '\\*'),
            default => $this->skip(1, $char),
        };
    }

    private function skip(int $length, string $output = ''): string
    {
        $this->pos += $length;

        return $output;
    }

    private function comment(): string
    {
        $end = strpos($this->source, "\n", $this->pos);
        $this->pos = false === $end ? \strlen($this->source) : $end + 1;

        return '';
    }

    /** Traduit un morceau à part (contenu d'une balise), avec les mêmes compteurs. */
    private function sub(string $latex): string
    {
        [$source, $pos] = [$this->source, $this->pos];
        $this->source = $latex;
        $this->pos = 0;
        $out = $this->sequence(null);
        [$this->source, $this->pos] = [$source, $pos];

        return $out;
    }

    /** Formule $…$, $$…$$ : gardée telle quelle (l'éditeur et la copie lisent le LaTeX des formules). */
    private function dollarMath(): string
    {
        $double = str_starts_with(substr($this->source, $this->pos, 2), '$$');
        $start = $this->pos + ($double ? 2 : 1);
        $end = $start;
        while (false !== ($end = strpos($this->source, $double ? '$$' : '$', $end))) {
            if ('\\' !== ($this->source[$end - 1] ?? '')) {
                break;
            }
            ++$end;
        }
        if (false === $end) {
            return $this->skip(1, '\\$');
        }

        return $this->mathFrom($start, $end, $double ? 2 : 1);
    }

    private function mathFrom(int $start, int $end, int $closing): string
    {
        $math = trim(substr($this->source, $start, $end - $start));
        $this->pos = $end + $closing;

        return '' === $math ? '' : '$'.str_replace('$', '\\$', $math).'$';
    }

    /** Groupe { … } : une déclaration (\bfseries, \em…) en tête met en forme tout le groupe. */
    private function group(): string
    {
        ++$this->pos;
        $style = null;
        if (preg_match('/\G\s*\\\\([A-Za-z]+)\b\s*/', $this->source, $m, 0, $this->pos) && isset(self::DECLARATIONS[$m[1]])) {
            $style = self::DECLARATIONS[$m[1]];
            $this->pos += \strlen($m[0]);
        }
        $inner = $this->sequence('}');

        return null === $style ? $inner : $this->styled($inner, $style);
    }

    private function command(): string
    {
        ++$this->pos;
        if (!preg_match('/\G([A-Za-z]+\*?|.)/su', $this->source, $m, 0, $this->pos)) {
            return '';
        }
        $name = $m[1];
        $this->pos += \strlen($name);
        $base = rtrim($name, '*');

        if ('\\' === $name) {
            $this->optional();

            return "\x03";
        }
        if (isset(self::ESCAPED[$name])) {
            return self::ESCAPED[$name];
        }
        if (isset(self::ACCENTS[$name])) {
            $letter = $this->rawArgument();

            return self::ACCENTS[$name][$letter] ?? $letter;
        }
        if (\in_array($base, self::BREAKS, true)) {
            $this->spaces();

            return "\x03";
        }
        if (isset(self::CHARS[$base])) {
            $this->emptyGroup();

            return self::CHARS[$base];
        }
        if (isset(self::STYLED[$base])) {
            $style = self::STYLED[$base];

            return 'code' === $style ? $this->code($this->rawArgument()) : $this->styled($this->argument(), $style);
        }
        if (\in_array($base, self::PLAIN, true)) {
            return $this->argument();
        }
        if (isset(self::DECLARATIONS[$base])) {
            // Déclaration ailleurs qu'en tête d'un groupe { … } : sa portée n'est pas sûre, elle est retirée
            $this->count($this->ignored, $base);
            $this->spaces();

            return '';
        }
        if (\array_key_exists($base, self::LAYOUT)) {
            $this->count($this->ignored, $base);
            $this->spaces();
            if ('*' === ($this->source[$this->pos] ?? '')) {
                ++$this->pos;
            }
            $this->optional();
            for ($i = 0; $i < self::LAYOUT[$base]; ++$i) {
                $this->rawArgument();
            }
            $this->spaces();

            return \in_array($base, ['newpage', 'clearpage', 'cleardoublepage', 'pagebreak'], true) ? "\x03" : '';
        }

        return match ($base) {
            '(' => $this->delimitedMath('\\)'),
            '[' => $this->delimitedMath('\\]'),
            'verb' => $this->verb(),
            'begin' => $this->begin(),
            'end' => $this->end(),
            'textcolor', 'colorbox' => '' !== $this->rawArgument() ? $this->argument() : '',
            'href' => (static fn (string $url, string $text): string => $text.' ('.$url.')')($this->rawArgument(), $this->argument()),
            'footnote' => ' ('.$this->argument().')',
            'includegraphics' => $this->image(),
            'def', 'newcommand', 'renewcommand' => $this->definition($base),
            default => $this->unknownCommand($base),
        };
    }

    private function unknownCommand(string $name): string
    {
        $this->count($this->unknown, $name);
        $this->spaces();
        // Ses arguments éventuels gardent leur texte
        $out = '';
        while ('{' === ($this->source[$this->pos] ?? '')) {
            $out .= $this->group();
        }

        return $out;
    }

    /** \def\nom{…}, \newcommand{\nom}[n]{…} : retirées, comptées comme mise en page. */
    private function definition(string $name): string
    {
        $this->count($this->ignored, $name);
        if ('def' === $name && preg_match('/\G\s*\\\\[A-Za-z]+[^{]*/', $this->source, $m, 0, $this->pos)) {
            $this->pos += \strlen($m[0]);
        } else {
            $this->rawArgument();
            $this->optional();
            $this->optional();
        }
        $this->rawArgument();

        return '';
    }

    private function image(): string
    {
        ++$this->images;
        $this->optional();
        $this->rawArgument();

        return '';
    }

    private function delimitedMath(string $closing): string
    {
        $end = strpos($this->source, $closing, $this->pos);
        if (false === $end) {
            return '';
        }

        return $this->mathFrom($this->pos, $end, \strlen($closing));
    }

    /** \verb|x| → `x` */
    private function verb(): string
    {
        $delimiter = $this->source[$this->pos] ?? '';
        $end = '' === $delimiter ? false : strpos($this->source, $delimiter, $this->pos + 1);
        if (false === $end) {
            return '';
        }
        $inner = substr($this->source, $this->pos + 1, $end - $this->pos - 1);
        $this->pos = $end + 1;

        return $this->inlineCode($inner);
    }

    private function begin(): string
    {
        $env = trim($this->rawArgument());
        if ('verbatim' === $env || 'lstlisting' === $env) {
            $this->optional();
            $end = strpos($this->source, '\\end{'.$env.'}', $this->pos);
            $body = substr($this->source, $this->pos, false === $end ? null : $end - $this->pos);
            $this->pos = false === $end ? \strlen($this->source) : $end + \strlen('\\end{'.$env.'}');
            $body = trim($body, "\r\n");

            // Retraits et sauts de ligne du code protégés de la remise en forme des espaces (convert())
            return '' === $body ? '' : "\x03```\x03".str_replace(["\r", "\n", ' ', "\t"], ['', "\x05", "\x04", "\x04\x04\x04\x04"], $body)."\x03```\x03";
        }
        if (\in_array($env, self::WRAPPERS, true)) {
            if (!\in_array($env, ['itemize', 'enumerate', 'description'], true)) {
                $this->count($this->ignored, 'begin{'.$env.'}');
            }
            $this->optional();
            if ('minipage' === $env) {
                $this->rawArgument();
            }
            if ('multicols' === $env) {
                $this->rawArgument();
            }

            return "\x03";
        }
        $this->count($this->unknown, 'begin{'.$env.'}');

        return "\x03";
    }

    private function end(): string
    {
        $this->rawArgument();

        return "\x03";
    }

    /** Code en ligne : contenu de \texttt lu sans mise en forme, échappements LaTeX résolus. */
    private function code(string $latex): string
    {
        // ~ insécable → espace (avant de résoudre \textasciitilde, qui donne un vrai tilde)
        $latex = (string) preg_replace('/(?<!\\\\)~/', ' ', $latex);
        $text = (string) preg_replace_callback('/\\\\([A-Za-z]+)(?:\{\})?\s?|\\\\(.)/su', static function (array $m): string {
            if ('' !== $m[1]) {
                return match ($m[1]) {
                    'textasciitilde' => '~', 'textbackslash' => '\\', 'textasciicircum' => '^', 'textless' => '<', 'textgreater' => '>',
                    'textbar' => '|', 'textunderscore' => '_', 'textdollar' => '$', 'ldots' => '...',
                    default => '',
                };
            }

            return match ($m[2]) {
                '\\' => ' ',
                '~' => '~',
                default => $m[2],
            };
        }, $latex);
        // Groupes vides et accolades : >{}> → >>
        $text = str_replace(['{', '}'], '', $text);

        return $this->inlineCode($text);
    }

    private function inlineCode(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ('' === $text) {
            return '';
        }

        // Un accent grave dans le code fermerait la balise : texte simple
        return str_contains($text, '`') ? $text : '`'.$text.'`';
    }

    /** Gras ou italique autour d'un texte déjà traduit ; les espaces restent dehors. */
    private function styled(string $inner, string $style): string
    {
        if ('code' === $style) {
            return $this->inlineCode($inner);
        }
        $trimmed = trim($inner);
        // Pas de mise en forme autour du code, d'une autre mise en forme ou d'un saut de ligne : le texte est gardé
        if ('' === $trimmed || str_contains($trimmed, '`') || str_contains($trimmed, "\x03") || preg_match('/(?<!\\\\)\*/', $trimmed)) {
            return $inner;
        }
        $mark = 'b' === $style ? '**' : '*';
        $before = str_starts_with($inner, ' ') ? ' ' : '';
        $after = str_ends_with($inner, ' ') ? ' ' : '';

        return $before.$mark.$trimmed.$mark.$after;
    }

    /** Argument { … } traduit, ou un seul caractère. */
    private function argument(): string
    {
        $this->spaces();
        if ('{' === ($this->source[$this->pos] ?? '')) {
            ++$this->pos;

            return $this->sequence('}');
        }

        return $this->pos < \strlen($this->source) ? $this->atom() : '';
    }

    /** Argument { … } brut, accolades équilibrées, ou un seul caractère. */
    private function rawArgument(): string
    {
        $this->spaces();
        if ('{' !== ($this->source[$this->pos] ?? '')) {
            if ('\\' === ($this->source[$this->pos] ?? '') && preg_match('/\G\\\\[A-Za-z]+/', $this->source, $m, 0, $this->pos)) {
                $this->pos += \strlen($m[0]);

                return $m[0];
            }

            return $this->source[$this->pos++] ?? '';
        }
        $depth = 0;
        $start = $this->pos + 1;
        for ($i = $this->pos; $i < \strlen($this->source); ++$i) {
            if ('\\' === $this->source[$i]) {
                ++$i;
            } elseif ('{' === $this->source[$i]) {
                ++$depth;
            } elseif ('}' === $this->source[$i] && 0 === --$depth) {
                $this->pos = $i + 1;

                return substr($this->source, $start, $i - $start);
            }
        }
        $this->pos = \strlen($this->source);

        return substr($this->source, $start);
    }

    /** Argument optionnel [ … ], sauté. */
    private function optional(): void
    {
        if (preg_match('/\G\s*\[[^\]]*\]/', $this->source, $m, 0, $this->pos)) {
            $this->pos += \strlen($m[0]);
        }
    }

    private function emptyGroup(): void
    {
        if (str_starts_with(substr($this->source, $this->pos, 2), '{}')) {
            $this->pos += 2;
        } elseif (' ' === ($this->source[$this->pos] ?? '')) {
            // L'espace qui suit une commande sans argument la termine : il ne s'imprime pas
            ++$this->pos;
        }
    }

    private function spaces(): void
    {
        while (\in_array($this->source[$this->pos] ?? '', [' ', "\t"], true)) {
            ++$this->pos;
        }
    }

    /** @param array<string, int> $counter */
    private function count(array &$counter, string $name): void
    {
        $counter['\\'.$name] = ($counter['\\'.$name] ?? 0) + 1;
    }
}
