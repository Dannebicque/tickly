<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Évalue les valeurs et formules d'un barème AMC (b=NB-1, formula="max(0,NBC-NMC)", haut=3…).
 *
 * AMC confie ces calculs à Perl ; Tickly ne lit qu'un sous-ensemble sûr, celui de la documentation d'AMC :
 * nombres, variables, + - * / % **, comparaisons (== != < <= > >=), && || !, test « a ? b : c »,
 * parenthèses et fonctions min, max, int, abs.
 */
final class Expression
{
    private const array FUNCTIONS = ['min', 'max', 'int', 'abs'];

    /** @var list<array{string, string}> jetons [type, valeur] */
    private array $tokens = [];
    private int $pos = 0;
    /** @var \Closure(string): (float|null) */
    private \Closure $variable;

    /**
     * @param \Closure(string): (float|null) $variable valeur d'une variable, null si elle n'est pas définie
     *
     * @throws ScoringException
     */
    public static function evaluate(string $expression, \Closure $variable): float
    {
        $parser = new self();
        $parser->tokens = self::tokenize($expression);
        $parser->variable = $variable;
        if ([] === $parser->tokens) {
            throw new ScoringException('Valeur vide.');
        }
        $value = $parser->ternary();
        if ($parser->pos < \count($parser->tokens)) {
            throw new ScoringException(\sprintf('« %s » : « %s » inattendu.', $expression, $parser->tokens[$parser->pos][1]));
        }

        return $value;
    }

    /**
     * Variables citées par une expression, pour vérifier un barème sans le calculer.
     *
     * @return list<string>
     *
     * @throws ScoringException
     */
    public static function variables(string $expression): array
    {
        $names = [];
        foreach (self::tokenize($expression) as [$type, $value]) {
            if ('name' === $type && !\in_array($value, self::FUNCTIONS, true)) {
                $names[] = $value;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return list<array{string, string}>
     *
     * @throws ScoringException
     */
    private static function tokenize(string $expression): array
    {
        $tokens = [];
        $length = \strlen($expression);
        $i = 0;
        while ($i < $length) {
            $rest = substr($expression, $i);
            if (preg_match('/^\s+/', $rest, $m)) {
                $i += \strlen($m[0]);
                continue;
            }
            if (preg_match('/^(\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?/', $rest, $m)) {
                $tokens[] = ['num', $m[0]];
            } elseif (preg_match('/^[A-Za-z_][A-Za-z0-9_]*/', $rest, $m)) {
                $tokens[] = ['name', $m[0]];
            } elseif (preg_match('/^(\*\*|==|!=|<=|>=|&&|\|\||[-+*\/%<>!?:(),])/', $rest, $m)) {
                $tokens[] = ['op', $m[0]];
            } else {
                throw new ScoringException(\sprintf('« %s » : caractère « %s » non pris en charge.', $expression, $rest[0]));
            }
            $i += \strlen($m[0]);
        }

        return $tokens;
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->pos][1] ?? null;
    }

    private function accept(string $op): bool
    {
        if (isset($this->tokens[$this->pos]) && 'op' === $this->tokens[$this->pos][0] && $op === $this->tokens[$this->pos][1]) {
            ++$this->pos;

            return true;
        }

        return false;
    }

    private function expect(string $op): void
    {
        if (!$this->accept($op)) {
            throw new ScoringException(\sprintf('« %s » attendu.', $op));
        }
    }

    private function ternary(): float
    {
        $condition = $this->or();
        if (!$this->accept('?')) {
            return $condition;
        }
        $then = $this->ternary();
        $this->expect(':');
        $else = $this->ternary();

        return 0.0 !== $condition ? $then : $else;
    }

    private function or(): float
    {
        $value = $this->and();
        while ($this->accept('||')) {
            $right = $this->and();
            $value = (0.0 !== $value || 0.0 !== $right) ? 1.0 : 0.0;
        }

        return $value;
    }

    private function and(): float
    {
        $value = $this->comparison();
        while ($this->accept('&&')) {
            $right = $this->comparison();
            $value = (0.0 !== $value && 0.0 !== $right) ? 1.0 : 0.0;
        }

        return $value;
    }

    private function comparison(): float
    {
        $value = $this->sum();
        while (\in_array($op = $this->peek(), ['==', '!=', '<', '<=', '>', '>='], true) && $this->accept($op)) {
            $right = $this->sum();
            $value = match ($op) {
                '==' => abs($value - $right) < 1e-9,
                '!=' => abs($value - $right) >= 1e-9,
                '<' => $value < $right,
                '<=' => $value <= $right,
                '>' => $value > $right,
                default => $value >= $right,
            } ? 1.0 : 0.0;
        }

        return $value;
    }

    private function sum(): float
    {
        $value = $this->product();
        while (\in_array($op = $this->peek(), ['+', '-'], true) && $this->accept($op)) {
            $right = $this->product();
            $value = '+' === $op ? $value + $right : $value - $right;
        }

        return $value;
    }

    private function product(): float
    {
        $value = $this->unary();
        while (\in_array($op = $this->peek(), ['*', '/', '%'], true) && $this->accept($op)) {
            $right = $this->unary();
            if ('*' === $op) {
                $value *= $right;
                continue;
            }
            if (0.0 === $right) {
                throw new ScoringException('Division par zéro.');
            }
            // % de Perl : sur des entiers, du signe du diviseur
            $value = '/' === $op ? $value / $right : (float) ((int) $value - (int) $right * (int) floor((int) $value / (int) $right));
        }

        return $value;
    }

    private function unary(): float
    {
        if ($this->accept('-')) {
            return -$this->unary();
        }
        if ($this->accept('+')) {
            return $this->unary();
        }
        if ($this->accept('!')) {
            return 0.0 === $this->unary() ? 1.0 : 0.0;
        }

        return $this->power();
    }

    private function power(): float
    {
        $base = $this->primary();
        if ($this->accept('**')) {
            // Associatif à droite, et plus prioritaire que le moins unaire à gauche, comme en Perl
            return $base ** $this->unary();
        }

        return $base;
    }

    private function primary(): float
    {
        $token = $this->tokens[$this->pos] ?? null;
        if (null === $token) {
            throw new ScoringException('Expression incomplète.');
        }
        ++$this->pos;
        [$type, $value] = $token;

        if ('num' === $type) {
            return (float) $value;
        }
        if ('op' === $type && '(' === $value) {
            $inner = $this->ternary();
            $this->expect(')');

            return $inner;
        }
        if ('name' !== $type) {
            throw new ScoringException(\sprintf('« %s » inattendu.', $value));
        }

        if (\in_array($value, self::FUNCTIONS, true) && '(' === $this->peek()) {
            $this->expect('(');
            $args = [$this->ternary()];
            while ($this->accept(',')) {
                $args[] = $this->ternary();
            }
            $this->expect(')');

            return match ($value) {
                'min' => min($args),
                'max' => max($args),
                'int' => (float) (int) $args[0],
                default => abs($args[0]),
            };
        }

        return ($this->variable)($value) ?? throw new ScoringException(\sprintf('Variable %s inconnue.', $value));
    }
}
