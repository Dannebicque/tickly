<?php

declare(strict_types=1);

namespace App\Typst;

use App\Exam\RichText;

/**
 * Convertit les formules LaTeX des énoncés ($…$, comme dans l'éditeur et KaTeX)
 * en mathématiques Typst, pour la copie imprimée.
 *
 * Couvre l'usage courant au lycée et en licence : fractions, racines, puissances
 * et indices, lettres grecques, ensembles, relations, flèches, sommes, intégrales,
 * limites, fonctions usuelles, accents, \text{}. Une commande inconnue est écrite
 * telle quelle en caractères droits et signalée : la copie se compile toujours.
 */
final class LatexToTypst
{
    /** Commandes sans argument → symbole Typst. */
    private const SYMBOLS = [
        // Grec
        'alpha' => 'alpha', 'beta' => 'beta', 'gamma' => 'gamma', 'delta' => 'delta', 'epsilon' => 'epsilon.alt', 'varepsilon' => 'epsilon',
        'zeta' => 'zeta', 'eta' => 'eta', 'theta' => 'theta', 'vartheta' => 'theta.alt', 'iota' => 'iota', 'kappa' => 'kappa', 'lambda' => 'lambda',
        'mu' => 'mu', 'nu' => 'nu', 'xi' => 'xi', 'pi' => 'pi', 'varpi' => 'pi.alt', 'rho' => 'rho', 'varrho' => 'rho.alt', 'sigma' => 'sigma',
        'varsigma' => 'sigma.alt', 'tau' => 'tau', 'upsilon' => 'upsilon', 'phi' => 'phi.alt', 'varphi' => 'phi', 'chi' => 'chi', 'psi' => 'psi', 'omega' => 'omega',
        'Gamma' => 'Gamma', 'Delta' => 'Delta', 'Theta' => 'Theta', 'Lambda' => 'Lambda', 'Xi' => 'Xi', 'Pi' => 'Pi', 'Sigma' => 'Sigma',
        'Upsilon' => 'Upsilon', 'Phi' => 'Phi', 'Psi' => 'Psi', 'Omega' => 'Omega',
        // Opérateurs et relations
        'times' => 'times', 'cdot' => 'dot.op', 'div' => 'div', 'pm' => 'plus.minus', 'mp' => 'minus.plus', 'ast' => 'ast',
        'le' => 'lt.eq', 'leq' => 'lt.eq', 'leqslant' => 'lt.eq.slant', 'ge' => 'gt.eq', 'geq' => 'gt.eq', 'geqslant' => 'gt.eq.slant',
        'neq' => 'eq.not', 'ne' => 'eq.not', 'approx' => 'approx', 'simeq' => 'tilde.eq', 'sim' => 'tilde.op', 'equiv' => 'equiv', 'propto' => 'prop',
        'll' => 'lt.double', 'gg' => 'gt.double', 'perp' => 'perp', 'parallel' => 'parallel', 'mid' => 'divides',
        'in' => 'in', 'notin' => 'in.not', 'ni' => 'in.rev', 'subset' => 'subset', 'subseteq' => 'subset.eq', 'supset' => 'supset', 'supseteq' => 'supset.eq',
        'cup' => 'union', 'cap' => 'inter', 'setminus' => 'without', 'emptyset' => 'emptyset', 'varnothing' => 'emptyset',
        'forall' => 'forall', 'exists' => 'exists', 'neg' => 'not', 'lnot' => 'not', 'land' => 'and', 'wedge' => 'and', 'lor' => 'or', 'vee' => 'or',
        'to' => 'arrow.r', 'rightarrow' => 'arrow.r', 'leftarrow' => 'arrow.l', 'mapsto' => 'arrow.r.bar', 'longrightarrow' => 'arrow.r.long',
        'Rightarrow' => 'arrow.r.double', 'implies' => 'arrow.r.double', 'Leftarrow' => 'arrow.l.double', 'Leftrightarrow' => 'arrow.l.r.double',
        'iff' => 'arrow.l.r.double', 'leftrightarrow' => 'arrow.l.r', 'uparrow' => 'arrow.t', 'downarrow' => 'arrow.b',
        'infty' => 'infinity', 'partial' => 'partial', 'nabla' => 'nabla', 'degree' => 'degree', 'circ' => 'compose', 'angle' => 'angle',
        'ldots' => 'dots.h', 'dots' => 'dots.h', 'cdots' => 'dots.h.c', 'vdots' => 'dots.v', 'prime' => 'prime', 'ell' => 'ell', 'hbar' => 'planck.reduce',
        'langle' => 'chevron.l', 'rangle' => 'chevron.r', 'lfloor' => 'floor.l', 'rfloor' => 'floor.r', 'lceil' => 'ceil.l', 'rceil' => 'ceil.r',
        'vert' => 'bar.v', 'colon' => 'colon', 'Vert' => 'bar.v.double',
        // Grands opérateurs et fonctions
        'sum' => 'sum', 'prod' => 'product', 'int' => 'integral', 'iint' => 'integral.double', 'oint' => 'integral.cont', 'lim' => 'lim',
        'sin' => 'sin', 'cos' => 'cos', 'tan' => 'tan', 'arcsin' => 'arcsin', 'arccos' => 'arccos', 'arctan' => 'arctan', 'sinh' => 'sinh', 'cosh' => 'cosh', 'tanh' => 'tanh',
        'ln' => 'ln', 'log' => 'log', 'exp' => 'exp', 'min' => 'min', 'max' => 'max', 'sup' => 'sup', 'inf' => 'inf', 'det' => 'det', 'gcd' => 'gcd', 'deg' => 'deg',
        'limsup' => 'limsup', 'liminf' => 'liminf', 'arg' => 'arg', 'dim' => 'dim', 'ker' => 'ker',
        // Espaces
        ',' => 'thin', ';' => 'med', ':' => 'med', '>' => 'med', '!' => '', 'quad' => 'quad', 'qquad' => 'wide', ' ' => 'space',
        // Caractères échappés
        '{' => '\{', '}' => '\}', '%' => '%', '$' => '\$', '&' => '\&', '#' => '\#', '_' => '\_',
    ];

    /** Commandes à un argument → fonction Typst. */
    private const FUNCTIONS = [
        'sqrt' => 'sqrt', 'overline' => 'overline', 'underline' => 'underline', 'bar' => 'macron', 'vec' => 'arrow', 'overrightarrow' => 'arrow',
        'hat' => 'hat', 'widehat' => 'hat', 'tilde' => 'tilde', 'widetilde' => 'tilde', 'dot' => 'dot', 'ddot' => 'dot.double',
        'mathbf' => 'bold', 'boldsymbol' => 'bold', 'mathit' => 'italic', 'mathrm' => 'upright', 'operatorname' => 'op', 'mathcal' => 'cal', 'mathscr' => 'scr',
        'mathfrak' => 'frak', 'abs' => 'abs', 'norm' => 'norm',
    ];

    /** Lettres d'ensembles : \mathbb{R} → RR. */
    private const BLACKBOARD = ['N' => 'NN', 'Z' => 'ZZ', 'Q' => 'QQ', 'R' => 'RR', 'C' => 'CC', 'K' => 'bb(K)', 'P' => 'bb(P)', 'E' => 'bb(E)'];

    private string $source = '';
    private int $pos = 0;
    /** @var list<string> */
    private array $unknown = [];

    /** @param array<string, string> $appendixLetters lettre de chaque annexe, par clé (App\Exam\Appendices::letters) */
    public function __construct(private readonly array $appendixLetters = [])
    {
    }

    /**
     * Découpe un texte en morceaux de texte simple, de formules converties, de code et d'images
     * (App\Exam\RichText). Une image est cherchée dans images/, à côté du gabarit (ExamImages::typstFiles) ;
     * un renvoi à une annexe devient « annexe A ».
     *
     * @return list<array{t: string, w?: 'b'|'i'}|array{m: string, w?: 'b'|'i'}|array{c: string, lang: string, b: bool}|array{i: string, alt: string}>
     */
    public function segments(string $text): array
    {
        $segments = [];
        foreach (RichText::tokens($text) as $token) {
            if (isset($token['t'])) {
                // Gras (w: b) et italique (w: i) : posés sur chaque morceau de texte ou de formule
                foreach (RichText::emphasis($token['t']) as [$part, $style]) {
                    foreach ($this->mathSegments($part) as $segment) {
                        $segments[] = '' === $style ? $segment : $segment + ['w' => $style];
                    }
                }
            } elseif (isset($token['img'])) {
                $segments[] = ['i' => 'images/'.$token['img'], 'alt' => $token['alt']];
            } elseif (isset($token['ref'])) {
                $segments[] = ['t' => 'annexe '.($this->appendixLetters[$token['ref']] ?? '?')];
            } else {
                $segments[] = $token;
            }
        }

        return $segments;
    }

    /**
     * Texte simple et formules $…$.
     *
     * @return list<array{t: string}|array{m: string}>
     */
    private function mathSegments(string $text): array
    {
        $segments = [];
        $plain = '';
        $parts = preg_split('/(?<!\\\\)\$/u', $text) ?: [$text];
        $last = \count($parts) - 1;
        foreach ($parts as $i => $part) {
            // Une formule est entre deux $ ; un $ sans partenaire reste du texte
            if (1 === $i % 2 && $i < $last) {
                if ('' !== trim($part)) {
                    if ('' !== $plain) {
                        $segments[] = ['t' => $plain];
                        $plain = '';
                    }
                    $segments[] = ['m' => $this->math($part)];
                }
                continue;
            }
            $plain .= str_replace('\\$', '$', (1 === $i % 2 ? '$' : '').$part);
        }
        if ('' !== $plain) {
            $segments[] = ['t' => $plain];
        }

        return $segments;
    }

    /** Convertit une formule (sans les $) en code mathématique Typst. */
    public function math(string $latex): string
    {
        $this->source = $latex;
        $this->pos = 0;
        $out = $this->sequence(null);

        return trim((string) preg_replace('/ {2,}/', ' ', $out));
    }

    /** @return list<string> commandes LaTeX non reconnues depuis la création */
    public function unknownCommands(): array
    {
        return array_values(array_unique($this->unknown));
    }

    /** Lit jusqu'à la fin ou jusqu'au délimiteur fermant donné. */
    private function sequence(?string $until): string
    {
        $out = '';
        while ($this->pos < \strlen($this->source)) {
            $char = $this->source[$this->pos];
            if (null !== $until && $char === $until) {
                ++$this->pos;

                return $out;
            }
            $atom = $this->atom();
            // Exposant, indice, prime : collés à ce qui précède
            if ('' !== $atom && \in_array($atom[0], ['^', '_', '\''], true)) {
                $out = rtrim($out);
            }
            // Lettres et chiffres voisins séparés : « ab » serait lu comme un nom de variable
            if ('' !== $out && '' !== $atom && ctype_alpha($atom[0]) && ctype_alnum($out[-1])) {
                $out .= ' ';
            } elseif ('' !== $out && '' !== $atom && ctype_digit($atom[0]) && ctype_alpha($out[-1])) {
                $out .= ' ';
            }
            $out .= $atom;
        }

        return $out;
    }

    /** Un élément : commande, groupe, attachement ou caractère. */
    private function atom(): string
    {
        $char = $this->source[$this->pos];

        if ('\\' === $char) {
            return $this->command();
        }
        if ('{' === $char) {
            ++$this->pos;

            return ' '.$this->sequence('}').' ';
        }
        if ('^' === $char || '_' === $char) {
            ++$this->pos;

            // Les parenthèses d'un exposant sont retirées à l'affichage par Typst
            return $char.'('.$this->argument().') ';
        }
        ++$this->pos;

        if (ctype_alpha($char)) {
            return $char;
        }
        if (ctype_digit($char)) {
            // Nombre décimal à virgule : 0,5 ou 0{,}5 → "0,5"
            if (preg_match('/\G\d*(?:\{,\}|,)\d+/', $this->source, $m, 0, $this->pos - 1)) {
                $this->pos += \strlen($m[0]) - 1;

                return ' "'.str_replace('{,}', ',', $m[0]).'" ';
            }

            return $char;
        }

        return match ($char) {
            ' ', "\t", "\n" => ' ',
            ',' => '\, ',
            ';' => '\; ',
            '/' => ' \/ ',
            '<' => ' lt ',
            '>' => ' gt ',
            '[' => ' \[ ',
            ']' => ' \] ',
            '"' => ' \" ',
            '#' => ' \# ',
            '@' => ' \@ ',
            '&' => ' \& ',
            '~' => ' ',
            '\'' => '\'',
            '(', ')', '|', '+', '-', '=', '.', '!', '?', '*', ':' => $char,
            default => $this->unicode($char),
        };
    }

    /** Caractère hors ASCII (accent, symbole déjà en Unicode) : gardé entre guillemets. */
    private function unicode(string $first): string
    {
        // Compléter le caractère UTF-8 commencé
        $length = match (true) {
            \ord($first) >= 0xF0 => 4,
            \ord($first) >= 0xE0 => 3,
            \ord($first) >= 0xC0 => 2,
            default => 1,
        };
        $char = $first.substr($this->source, $this->pos, $length - 1);
        $this->pos += $length - 1;

        return ' "'.$char.'" ';
    }

    private function command(): string
    {
        ++$this->pos; // la barre oblique inverse
        if (!preg_match('/\G([A-Za-z]+|.)/su', $this->source, $m, 0, $this->pos)) {
            return '';
        }
        $name = $m[1];
        $this->pos += \strlen($name);

        if (\array_key_exists($name, self::SYMBOLS)) {
            return ' '.self::SYMBOLS[$name].' ';
        }

        return match ($name) {
            'frac', 'dfrac', 'tfrac' => $this->fraction($name),
            'sqrt' => $this->root(),
            'text', 'textrm', 'textit', 'textbf', 'mbox', 'mathtt' => ' "'.addcslashes($this->rawGroup(), '"\\').'" ',
            'mathbb' => $this->blackboard(),
            'left', 'right', 'big', 'Big', 'bigg', 'Bigg', 'displaystyle', 'limits', 'nolimits' => ' ',
            'binom', 'dbinom' => ' binom('.$this->argument().', '.$this->argument().') ',
            default => \array_key_exists($name, self::FUNCTIONS)
                ? ' '.self::FUNCTIONS[$name].'('.$this->argument().') '
                : $this->unknownCommand($name),
        };
    }

    private function fraction(string $name): string
    {
        $fraction = 'frac('.$this->argument().', '.$this->argument().')';

        return ' '.('dfrac' === $name ? 'display('.$fraction.')' : $fraction).' ';
    }

    private function root(): string
    {
        if ('[' === ($this->source[$this->pos] ?? '')) {
            ++$this->pos;
            $index = $this->sequence(']');

            return ' root('.$index.', '.$this->argument().') ';
        }

        return ' sqrt('.$this->argument().') ';
    }

    private function blackboard(): string
    {
        $letter = trim($this->rawGroup());

        return ' '.(self::BLACKBOARD[$letter] ?? 'bb("'.addcslashes($letter, '"\\').'")').' ';
    }

    private function unknownCommand(string $name): string
    {
        $this->unknown[] = '\\'.$name;

        return ' upright("'.addcslashes($name, '"\\').'") ';
    }

    /** Argument d'une commande ou d'un exposant : un groupe {…} ou un seul élément, sans parenthèses. */
    private function argument(): string
    {
        while (' ' === ($this->source[$this->pos] ?? '')) {
            ++$this->pos;
        }
        if ($this->pos >= \strlen($this->source)) {
            return '';
        }
        if ('{' === $this->source[$this->pos]) {
            ++$this->pos;

            return trim($this->sequence('}'));
        }

        return trim($this->atom());
    }

    /** Contenu brut d'un groupe {…} (pour \text et \mathbb). */
    private function rawGroup(): string
    {
        while (' ' === ($this->source[$this->pos] ?? '')) {
            ++$this->pos;
        }
        if ('{' !== ($this->source[$this->pos] ?? '')) {
            return $this->source[$this->pos++] ?? '';
        }
        $depth = 0;
        $start = $this->pos + 1;
        for ($i = $this->pos; $i < \strlen($this->source); ++$i) {
            if ('{' === $this->source[$i]) {
                ++$depth;
            } elseif ('}' === $this->source[$i] && 0 === --$depth) {
                $this->pos = $i + 1;

                return substr($this->source, $start, $i - $start);
            }
        }
        $this->pos = \strlen($this->source);

        return substr($this->source, $start);
    }
}
