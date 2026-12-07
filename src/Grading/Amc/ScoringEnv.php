<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Réglages et variables d'une question pendant le calcul, comme AMC::ScoringEnv.
 *
 * Un réglage garde sa formule et ne se calcule qu'à la lecture, avec les variables du moment
 * (b=NB-1 dépend de la question). Un réglage vide (haut=, formula=) compte comme absent.
 */
final class ScoringEnv
{
    /** Réglages qui choisissent une méthode de calcul. */
    private const array METHODS = ['haut', 'mz', 'formula'];
    /** Réglages qui précisent le calcul case par case. */
    private const array BOX_VALUES = ['b', 'm'];

    /** @var array<string, string> réglages, dans l'ordre où ils ont été donnés */
    private array $directives = [];
    /** @var array<string, array{value: float, rw: bool}> */
    private array $variables = [];
    /** @var list<string> */
    private array $errors = [];

    /**
     * @param array<string, float> $globals variables posées par setglobal sur les questions précédentes
     */
    public function __construct(private array &$globals)
    {
        foreach ($globals as $name => $value) {
            $this->variables[$name] = ['value' => $value, 'rw' => true];
        }
    }

    /**
     * Ajoute un niveau de barème (épreuve, section, question…) : ses réglages l'emportent sur les précédents.
     *
     * Ajout de Tickly, qui empile des niveaux là où AMC n'a qu'un barème par défaut et celui de la question :
     * - un niveau qui donne b, m, haut, mz ou formula oublie les méthodes des niveaux précédents (haut, mz, formula),
     *   pour que « b=2,m=-1 » s'applique même si la règle de l'épreuve est « tout ou rien » ;
     * - un niveau qui donne haut, mz ou formula repart en plus des valeurs d'AMC pour b, m, d, p, P et MAX.
     *
     * @throws ScoringException
     */
    public function addLevel(string $strategy): void
    {
        $parsed = Directives::parse($strategy);
        $keys = array_column($parsed, 0);
        if (array_intersect($keys, [...self::METHODS, ...self::BOX_VALUES])) {
            foreach (self::METHODS as $key) {
                unset($this->directives[$key]);
            }
        }
        if (array_intersect($keys, self::METHODS)) {
            foreach (['p', 'P', 'MAX'] as $key) {
                unset($this->directives[$key]);
            }
            foreach (['b' => '1', 'm' => '0', 'd' => '0'] as $key => $value) {
                $this->set($key, $value);
            }
        }
        foreach ($parsed as [$key, $value]) {
            // Une clé redonnée passe en dernier, comme le rang d'AMC
            unset($this->directives[$key]);
            $this->directives[$key] = $value;
        }
    }

    public function withAnswer(string $strategy): self
    {
        $env = clone $this;
        foreach (Directives::parse($strategy) as [$key, $value]) {
            if (Directives::PLAIN !== $key && !self::isVariableAction($key)) {
                unset($env->directives[$key]);
                $env->directives[$key] = $value;
            }
        }

        return $env;
    }

    /** @return array<string, string> réglages en vigueur, dans l'ordre */
    public function directives(): array
    {
        return $this->directives;
    }

    public function has(string $key): bool
    {
        return '' !== ($this->directives[$key] ?? '');
    }

    /** @throws ScoringException */
    public function get(string $key): ?float
    {
        return $this->has($key) ? $this->evaluate($this->directives[$key]) : null;
    }

    public function set(string $key, string $value): void
    {
        unset($this->directives[$key]);
        $this->directives[$key] = $value;
    }

    public function setVariable(string $name, float $value, bool $readWrite = false, bool $unlock = false): void
    {
        if (!$unlock && isset($this->variables[$name]) && !$this->variables[$name]['rw']) {
            $this->errors[] = \sprintf('La variable %s ne peut pas être modifiée.', $name);

            return;
        }
        $this->variables[$name] = ['value' => $value, 'rw' => $readWrite];
    }

    public function variable(string $name): ?float
    {
        return $this->variables[$name]['value'] ?? null;
    }

    /**
     * set.X, default.X… d'une chaîne (réponse cochée) ou des réglages de la question.
     *
     * @param list<string> $actions parmi Directives::VARIABLE_ACTIONS
     *
     * @throws ScoringException
     */
    public function applyVariables(?string $strategy, array $actions): void
    {
        $parsed = null === $strategy ? array_map(null, array_keys($this->directives), array_values($this->directives)) : Directives::parse($strategy);
        // Comme AMC : toutes les valeurs par défaut, puis tous les set, etc.
        foreach (Directives::VARIABLE_ACTIONS as $action) {
            if (!\in_array($action, $actions, true)) {
                continue;
            }
            foreach ($parsed as [$key, $value]) {
                if (!str_starts_with($key, $action.'.')) {
                    continue;
                }
                $name = substr($key, \strlen($action) + 1);
                match ($action) {
                    'default' => isset($this->variables[$name]) ? null : $this->setVariable($name, $this->evaluate($value), true),
                    'set' => $this->setVariable($name, $this->evaluate($value)),
                    'setx' => $this->setVariable($name, $this->evaluate($value), false, true),
                    'setglobal' => $this->setGlobal($name, $this->evaluate($value)),
                    default => isset($this->variables[$name]) ? null : $this->errors[] = \sprintf('La variable %s est requise.', $name),
                };
            }
        }
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Calcule une valeur. Une variable jamais posée vaut 0, comme dans AMC.
     *
     * @throws ScoringException
     */
    public function evaluate(string $expression): float
    {
        return Expression::evaluate($expression, fn (string $name): float => $this->variables[$name]['value'] ?? 0.0);
    }

    private function setGlobal(string $name, float $value): void
    {
        $this->setVariable($name, $value, false, true);
        $this->globals[$name] = $value;
    }

    private static function isVariableAction(string $key): bool
    {
        $dot = strpos($key, '.');

        return false !== $dot && \in_array(substr($key, 0, $dot), Directives::VARIABLE_ACTIONS, true);
    }
}
