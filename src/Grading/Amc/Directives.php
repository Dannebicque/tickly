<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Lit une chaîne de barème AMC : « b=2,m=-0.5 », « haut=3 », « formula="max(0,NBC-NMC)" », « -2 »….
 *
 * Comme AMC, les réglages sont séparés par des virgules, et une valeur entre guillemets peut en contenir.
 * Tickly accepte aussi une virgule entre parenthèses sans guillemets : formula=max(0,NBC-NMC).
 */
final class Directives
{
    /** Réglages d'AMC repris par Tickly. */
    public const array KNOWN = ['b', 'm', 'e', 'v', 'd', 'p', 'P', 'mz', 'haut', 'MAX', 'auto', 'formula', 'force', 'bforce', 'mforce'];
    /** Préfixes des variables : set.X, setx.X, setglobal.X, default.X, requires.X. */
    public const array VARIABLE_ACTIONS = ['default', 'set', 'setx', 'setglobal', 'requires'];
    /** Réglages globaux d'AMC (\scoring{SUF=…} en tête de document), sans effet sur une question. */
    public const array GLOBAL = ['SUF', 'allowempty'];
    /** Clé d'une valeur seule, sans nom (« -2 » sur une réponse d'une question à réponse unique). */
    public const string PLAIN = '_PLAIN_';

    /**
     * @return list<array{string, string}> paires [clé, valeur], dans l'ordre
     *
     * @throws ScoringException
     */
    public static function parse(string $strategy): array
    {
        $parsed = [];
        foreach (self::split($strategy) as $part) {
            $part = trim($part);
            if ('' === $part) {
                continue;
            }
            $part = self::unquote($part);
            if (preg_match('/^([.a-zA-Z0-9_-]+)\s*=\s*(.*)$/s', $part, $m)) {
                $parsed[] = [$m[1], self::unquote(trim($m[2]))];
            } else {
                $parsed[] = [self::PLAIN, $part];
            }
        }

        return $parsed;
    }

    /**
     * Problèmes d'un barème, pour le signaler à la saisie : clé inconnue, valeur illisible.
     *
     * @return list<string>
     */
    public static function check(string $strategy): array
    {
        try {
            $parsed = self::parse($strategy);
        } catch (ScoringException $e) {
            return [$e->getMessage()];
        }
        $problems = [];
        foreach ($parsed as [$key, $value]) {
            if (self::PLAIN !== $key && !self::isKnown($key)) {
                $problems[] = \sprintf('Réglage « %s » inconnu.', $key);
                continue;
            }
            if (\in_array($key, self::GLOBAL, true)) {
                $problems[] = \sprintf('« %s » se règle avec la note finale de l\'épreuve, pas ici.', $key);
                continue;
            }
            // Valeur vide : efface le réglage hérité (formula=, haut=), comme dans AMC
            if ('' === $value) {
                continue;
            }
            try {
                Expression::evaluate($value, static fn (string $name): float => 7.0);
            } catch (ScoringException $e) {
                if ('Division par zéro.' === $e->getMessage()) {
                    continue; // dépend des valeurs : se verra au calcul
                }
                $problems[] = \sprintf('%s : %s', self::PLAIN === $key ? 'Valeur' : $key, $e->getMessage());
            }
        }

        return $problems;
    }

    public static function isKnown(string $key): bool
    {
        if (\in_array($key, self::KNOWN, true) || \in_array($key, self::GLOBAL, true)) {
            return true;
        }
        $dot = strpos($key, '.');

        return false !== $dot && \in_array(substr($key, 0, $dot), self::VARIABLE_ACTIONS, true) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', substr($key, $dot + 1));
    }

    /**
     * @param list<array{string, string}> $directives
     */
    public static function format(array $directives): string
    {
        $parts = [];
        foreach ($directives as [$key, $value]) {
            if (str_contains($value, ',')) {
                $value = '"'.$value.'"';
            }
            $parts[] = self::PLAIN === $key ? $value : $key.'='.$value;
        }

        return implode(',', $parts);
    }

    /**
     * @return list<string>
     *
     * @throws ScoringException
     */
    private static function split(string $strategy): array
    {
        $parts = [];
        $current = '';
        $quote = null;
        $depth = 0;
        foreach (mb_str_split($strategy) as $char) {
            if (null !== $quote) {
                $current .= $char;
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif ('(' === $char) {
                ++$depth;
            } elseif (')' === $char) {
                --$depth;
            } elseif (',' === $char && $depth <= 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if (null !== $quote) {
            throw new ScoringException('Guillemet non refermé.');
        }
        $parts[] = $current;

        return $parts;
    }

    private static function unquote(string $value): string
    {
        if (preg_match('/^([\'"])(.*)\1$/s', $value, $m)) {
            return $m[2];
        }

        return $value;
    }
}
