<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Expressions du barème (spécification, § 5.1) : lues et calculées ici, sans eval.
 *
 * L'expression est d'abord lue entièrement (fautes de syntaxe, variables inconnues), puis calculée :
 * une branche de conditionnelle non retenue n'est pas calculée, `&&` et `||` s'arrêtent dès que le résultat est connu.
 */
final class Formula
{
    private const array OPERATORS = ['||', '&&', '==', '!=', '<=', '>=', '<', '>', '+', '-', '*', '/', '%', '^', '!', '?', ':', '(', ')', ','];
    private const array COMPARISONS = ['==', '!=', '<', '<=', '>', '>='];

    /** @var list<array{string, string, int}> type (nombre, nom, signe), texte, position (à partir de 1) */
    private array $tokens = [];
    private int $index = 0;

    /**
     * @param list<string> $names variables connues
     */
    private function __construct(
        private readonly string $expression,
        private readonly array $names,
        private readonly ?string $key,
    ) {
    }

    /**
     * @param array<string, float> $variables
     *
     * @throws RuleException
     */
    public static function evaluate(string $expression, array $variables): float
    {
        return self::compile($expression, array_keys($variables))($variables);
    }

    /**
     * Lit l'expression et renvoie le calcul, à appeler avec les valeurs des variables.
     *
     * @param list<string> $names variables connues
     * @param string|null  $key   réglage du barème, cité dans les messages de lecture
     *
     * @return \Closure(array<string, float>): float
     *
     * @throws RuleException expression illisible ou variable inconnue
     */
    public static function compile(string $expression, array $names, ?string $key = null): \Closure
    {
        $reader = new self($expression, $names, $key);
        $reader->tokenize();
        if ([] === $reader->tokens) {
            throw $reader->unreadable('expression vide.');
        }
        $node = $reader->ternary();
        if ($reader->index < \count($reader->tokens)) {
            throw $reader->unexpected();
        }

        return static function (array $variables) use ($node): float {
            $value = $node($variables);
            if (!is_finite($value)) {
                throw new RuleException('Résultat impossible à calculer.');
            }

            return $value;
        };
    }

    private function tokenize(): void
    {
        $length = \strlen($this->expression);
        $position = 0;
        while ($position < $length) {
            $char = $this->expression[$position];
            if (ctype_space($char)) {
                ++$position;
                continue;
            }
            if (1 === preg_match('/\G(?:\d+(?:\.\d+)?|\.\d+)/', $this->expression, $match, 0, $position)) {
                $this->tokens[] = ['number', $match[0], $position + 1];
                $position += \strlen($match[0]);
                continue;
            }
            if (1 === preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $this->expression, $match, 0, $position)) {
                $this->tokens[] = ['name', $match[0], $position + 1];
                $position += \strlen($match[0]);
                continue;
            }
            foreach (self::OPERATORS as $operator) {
                if (0 === substr_compare($this->expression, $operator, $position, \strlen($operator))) {
                    $this->tokens[] = ['sign', $operator, $position + 1];
                    $position += \strlen($operator);
                    continue 2;
                }
            }

            throw $this->unreadable(\sprintf('caractère « %s » inattendu en position %d.', mb_substr(substr($this->expression, $position), 0, 1), $position + 1));
        }
    }

    /**
     * c ? a : b, associative à droite.
     *
     * @return \Closure(array<string, float>): float
     */
    private function ternary(): \Closure
    {
        $condition = $this->logicalOr();
        if (!$this->accept('?')) {
            return $condition;
        }
        $then = $this->ternary();
        $this->expect(':');
        $else = $this->ternary();

        return static fn (array $v): float => 0.0 != $condition($v) ? $then($v) : $else($v);
    }

    /**
     * @return \Closure(array<string, float>): float
     */
    private function logicalOr(): \Closure
    {
        $left = $this->logicalAnd();
        while ($this->accept('||')) {
            $right = $this->logicalAnd();
            $previous = $left;
            $left = static fn (array $v): float => (0.0 != $previous($v) || 0.0 != $right($v)) ? 1.0 : 0.0;
        }

        return $left;
    }

    /**
     * @return \Closure(array<string, float>): float
     */
    private function logicalAnd(): \Closure
    {
        $left = $this->comparison();
        while ($this->accept('&&')) {
            $right = $this->comparison();
            $previous = $left;
            $left = static fn (array $v): float => (0.0 != $previous($v) && 0.0 != $right($v)) ? 1.0 : 0.0;
        }

        return $left;
    }

    /**
     * Une seule comparaison : `a < b < c` est refusé.
     *
     * @return \Closure(array<string, float>): float
     */
    private function comparison(): \Closure
    {
        $left = $this->additive();
        $operator = $this->peekSign(self::COMPARISONS);
        if (null === $operator) {
            return $left;
        }
        ++$this->index;
        $right = $this->additive();
        if (null !== $this->peekSign(self::COMPARISONS)) {
            throw $this->unreadable('comparaisons enchaînées, utilisez « && ».');
        }

        return static function (array $v) use ($left, $right, $operator): float {
            $a = $left($v);
            $b = $right($v);

            return match ($operator) {
                '==' => $a == $b,
                '!=' => $a != $b,
                '<' => $a < $b,
                '<=' => $a <= $b,
                '>' => $a > $b,
                default => $a >= $b,
            } ? 1.0 : 0.0;
        };
    }

    /**
     * @return \Closure(array<string, float>): float
     */
    private function additive(): \Closure
    {
        $left = $this->multiplicative();
        while (null !== $operator = $this->peekSign(['+', '-'])) {
            ++$this->index;
            $right = $this->multiplicative();
            $previous = $left;
            $left = '+' === $operator
                ? static fn (array $v): float => $previous($v) + $right($v)
                : static fn (array $v): float => $previous($v) - $right($v);
        }

        return $left;
    }

    /**
     * @return \Closure(array<string, float>): float
     */
    private function multiplicative(): \Closure
    {
        $left = $this->unary();
        while (null !== $operator = $this->peekSign(['*', '/', '%'])) {
            ++$this->index;
            $right = $this->unary();
            $previous = $left;
            $left = match ($operator) {
                '*' => static fn (array $v): float => $previous($v) * $right($v),
                '/' => static function (array $v) use ($previous, $right): float {
                    $a = $previous($v);
                    $b = $right($v);
                    if (0.0 == $b) {
                        throw new RuleException('Division par zéro.');
                    }

                    return $a / $b;
                },
                default => static function (array $v) use ($previous, $right): float {
                    $a = $previous($v);
                    $b = $right($v);
                    if (0.0 == $b) {
                        throw new RuleException('Division par zéro.');
                    }

                    return fmod($a, $b);
                },
            };
        }

        return $left;
    }

    /**
     * -x, +x, !x : moins prioritaires que la puissance (-2^2 vaut -4).
     *
     * @return \Closure(array<string, float>): float
     */
    private function unary(): \Closure
    {
        $operator = $this->peekSign(['-', '+', '!']);
        if (null === $operator) {
            return $this->power();
        }
        ++$this->index;
        $operand = $this->unary();

        return match ($operator) {
            '-' => static fn (array $v): float => -$operand($v),
            '+' => $operand,
            default => static fn (array $v): float => 0.0 == $operand($v) ? 1.0 : 0.0,
        };
    }

    /**
     * a ^ b, associative à droite ; l'exposant peut être signé (2^-1).
     *
     * @return \Closure(array<string, float>): float
     */
    private function power(): \Closure
    {
        $base = $this->primary();
        if (!$this->accept('^')) {
            return $base;
        }
        $exponent = $this->unary();

        return static function (array $v) use ($base, $exponent): float {
            $a = $base($v);
            $b = $exponent($v);
            if (0.0 == $a && $b < 0) {
                throw new RuleException('Division par zéro.');
            }

            return $a ** $b;
        };
    }

    /**
     * @return \Closure(array<string, float>): float
     */
    private function primary(): \Closure
    {
        $token = $this->tokens[$this->index] ?? null;
        if (null === $token) {
            throw $this->unreadable('l\'expression est incomplète.');
        }
        [$type, $text] = $token;
        if ('number' === $type) {
            ++$this->index;
            $value = (float) $text;

            return static fn (array $v): float => $value;
        }
        if ('name' === $type) {
            ++$this->index;
            if ($this->accept('(')) {
                return $this->call($text);
            }
            if (!\in_array($text, $this->names, true)) {
                throw new RuleException(null === $this->key ? \sprintf('Variable inconnue : « %s ».', $text) : \sprintf('Variable inconnue pour « %s » : « %s ».', $this->key, $text));
            }

            return static fn (array $v): float => (float) ($v[$text] ?? throw new RuleException(\sprintf('Variable inconnue : « %s ».', $text)));
        }
        if ($this->accept('(')) {
            $inner = $this->ternary();
            $this->expect(')');

            return $inner;
        }

        throw $this->unexpected();
    }

    /**
     * Appel de fonction, après la parenthèse ouvrante.
     *
     * @return \Closure(array<string, float>): float
     */
    private function call(string $name): \Closure
    {
        if (!\in_array($name, ['min', 'max', 'abs', 'ent', 'arrondi'], true)) {
            throw $this->unreadable(\sprintf('fonction inconnue « %s ».', $name));
        }
        $arguments = [$this->ternary()];
        while ($this->accept(',')) {
            $arguments[] = $this->ternary();
        }
        $this->expect(')');
        if (!\in_array($name, ['min', 'max'], true) && 1 !== \count($arguments)) {
            throw $this->unreadable(\sprintf('« %s » prend un seul argument.', $name));
        }

        return static function (array $v) use ($name, $arguments): float {
            $values = array_map(static fn (\Closure $argument): float => $argument($v), $arguments);

            return match ($name) {
                'min' => min($values),
                'max' => max($values),
                'abs' => abs($values[0]),
                'ent' => floor($values[0]),
                // round() de PHP arrondit le demi en s'éloignant de zéro.
                default => round($values[0]),
            };
        };
    }

    private function accept(string $sign): bool
    {
        $token = $this->tokens[$this->index] ?? null;
        if (null !== $token && 'sign' === $token[0] && $sign === $token[1]) {
            ++$this->index;

            return true;
        }

        return false;
    }

    private function expect(string $sign): void
    {
        if (!$this->accept($sign)) {
            if (!isset($this->tokens[$this->index])) {
                throw $this->unreadable(\sprintf('« %s » attendu en fin d\'expression.', $sign));
            }
            [, $text, $position] = $this->tokens[$this->index];
            throw $this->unreadable(\sprintf('« %s » attendu en position %d, « %s » trouvé.', $sign, $position, $text));
        }
    }

    /**
     * @param list<string> $signs
     */
    private function peekSign(array $signs): ?string
    {
        $token = $this->tokens[$this->index] ?? null;
        if (null !== $token && 'sign' === $token[0] && \in_array($token[1], $signs, true)) {
            return $token[1];
        }

        return null;
    }

    private function unexpected(): RuleException
    {
        if (!isset($this->tokens[$this->index])) {
            return $this->unreadable('l\'expression est incomplète.');
        }
        [, $text, $position] = $this->tokens[$this->index];

        return $this->unreadable(\sprintf('« %s » inattendu en position %d.', $text, $position));
    }

    private function unreadable(string $detail): RuleException
    {
        return new RuleException(null === $this->key
            ? 'Expression illisible : '.$detail
            : \sprintf('Expression illisible pour « %s » : %s', $this->key, $detail));
    }
}
