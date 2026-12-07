<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Un barème lu : réglages `clé=valeur` d'une question (épreuve, section, question) ou d'une réponse.
 *
 * Les valeurs sont gardées en texte et calculées pour chaque copie (spécification, §§ 2 et 5).
 */
final readonly class RuleSet
{
    public const string CORRECT = 'juste';
    public const string WRONG = 'faux';
    public const string BLANK = 'vide';
    public const string INCOHERENT = 'incoherent';
    public const string ALL_OR_NOTHING = 'toutourien';
    public const string DEDUCTION = 'retrait';
    public const string PER_ERROR = 'parerreur';
    public const string FORMULA = 'formule';
    public const string OFFSET = 'decalage';
    public const string FLOOR = 'plancher';
    public const string CEILING = 'plafond';
    public const string MAX = 'max';
    /** Réponse d'une question à réponse unique : points si elle est la seule cochée. */
    public const string POINTS = 'points';

    /** Clés d'une question, dans l'ordre du tableau 2.1. */
    public const array QUESTION_KEYS = [
        self::CORRECT, self::WRONG, self::BLANK, self::INCOHERENT, self::ALL_OR_NOTHING, self::DEDUCTION,
        self::PER_ERROR, self::FORMULA, self::OFFSET, self::FLOOR, self::CEILING, self::MAX,
    ];
    /** Clés d'une réponse. */
    public const array ANSWER_KEYS = [self::POINTS, self::CORRECT, self::WRONG];
    /** Clés qui fixent la méthode de calcul. */
    public const array METHOD_KEYS = [self::ALL_OR_NOTHING, self::DEDUCTION, self::FORMULA];

    /** Variables des expressions (§ 5.2). */
    public const array VARIABLES = ['CASES', 'ATTENDUES', 'COCHEES', 'BONNES', 'MAUVAISES', 'OUBLIEES', 'ERREURS', 'POINTS', 'UNIQUE'];

    public const int MAX_LENGTH = 500;

    /**
     * @param array<string, string> $values
     */
    private function __construct(private array $values)
    {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param bool $answer barème d'une réponse plutôt que d'une question
     *
     * @throws RuleException tous les problèmes du texte
     */
    public static function parse(string $text, bool $answer = false): self
    {
        [$values, $problems] = self::read($text, $answer);
        if ([] !== $problems) {
            throw RuleException::fromProblems($problems);
        }

        return new self($values);
    }

    /**
     * Contrôle à la saisie (§ 7) : un message par problème, liste vide si le barème est bon.
     *
     * @param bool|null $single type de la question, s'il est connu : signale `points` sur une question à plusieurs
     *                          réponses, ou `juste`/`faux` sur une réponse de question à réponse unique
     *
     * @return list<string>
     */
    public static function problems(string $text, bool $answer = false, ?bool $single = null): array
    {
        [$values, $problems] = self::read($text, $answer);
        if ($answer && true === $single) {
            foreach ([self::CORRECT, self::WRONG] as $key) {
                if (isset($values[$key])) {
                    $problems[] = \sprintf('« %s » ne s\'emploie pas pour une réponse de question à réponse unique : utilisez « points ».', $key);
                }
            }
        }
        if ($answer && false === $single && isset($values[self::POINTS])) {
            $problems[] = '« points » ne s\'emploie que pour une question à réponse unique : utilisez « juste » et « faux ».';
        }

        // Calcul avec des variables d'exemple : les fautes de lecture sont déjà relevées par read(),
        // une erreur de calcul due aux valeurs d'exemple (division par zéro…) n'est pas une faute de saisie.
        $sample = array_fill_keys(self::VARIABLES, 1.0);
        $sample['CASES'] = 4.0;
        foreach ($values as $value) {
            try {
                Formula::evaluate($value, $sample);
            } catch (RuleException) {
                // Valeur d'exemple malheureuse : rien à signaler.
            }
        }

        return $problems;
    }

    /**
     * Superpose des barèmes du plus général au plus précis (§ 3).
     *
     * @param list<self> $levels
     */
    public static function inherit(array $levels): self
    {
        $values = [];
        foreach ($levels as $level) {
            // Une clé de méthode, ou `juste`/`faux` seuls (méthode « par case »), efface la méthode héritée.
            if (null !== $level->method() || $level->has(self::CORRECT) || $level->has(self::WRONG)) {
                foreach (self::METHOD_KEYS as $key) {
                    unset($values[$key]);
                }
            }
            foreach ($level->values as $key => $value) {
                $values[$key] = $value;
            }
        }

        return new self($values);
    }

    public function get(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->values[$key]);
    }

    /**
     * Clé de méthode donnée (`toutourien`, `retrait` ou `formule`), null pour la méthode « par case ».
     */
    public function method(): ?string
    {
        foreach (self::METHOD_KEYS as $key) {
            if (isset($this->values[$key])) {
                return $key;
            }
        }

        return null;
    }

    public function isEmpty(): bool
    {
        return [] === $this->values;
    }

    /**
     * Clés données, dans l'ordre du tableau 2.1 (`points` en premier pour une réponse).
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_values(array_filter(
            [self::POINTS, ...self::QUESTION_KEYS],
            fn (string $key): bool => isset($this->values[$key]),
        ));
    }

    public function toText(): string
    {
        return implode(', ', array_map(fn (string $key): string => $key.'='.$this->values[$key], $this->keys()));
    }

    /**
     * @return array{array<string, string>, list<string>}
     */
    private static function read(string $text, bool $answer): array
    {
        $problems = [];
        if (mb_strlen($text) > self::MAX_LENGTH) {
            $problems[] = \sprintf('Le barème dépasse %d caractères.', self::MAX_LENGTH);
        }
        if ('' === trim($text)) {
            return [[], $problems];
        }

        $allowed = $answer ? self::ANSWER_KEYS : self::QUESTION_KEYS;
        $values = [];
        foreach (self::split($text) as $setting) {
            $setting = trim($setting);
            if ('' === $setting) {
                $problems[] = 'Réglage vide : une virgule est en trop.';
                continue;
            }
            $equal = strpos($setting, '=');
            // « == » n'est pas le signe d'un réglage.
            if (false === $equal || '=' === ($setting[$equal + 1] ?? '')) {
                $problems[] = \sprintf('Réglage sans « = » : « %s ».', $setting);
                continue;
            }
            $key = trim(substr($setting, 0, $equal));
            $value = trim(substr($setting, $equal + 1));
            if (!\in_array($key, $allowed, true)) {
                $problems[] = $answer && \in_array($key, self::QUESTION_KEYS, true)
                    ? \sprintf('Réglage « %s » impossible pour une réponse.', $key)
                    : \sprintf('Réglage inconnu : « %s ».', $key);
                continue;
            }
            if ('' === $value) {
                $problems[] = \sprintf('Valeur manquante pour « %s ».', $key);
                continue;
            }
            try {
                Formula::compile($value, self::VARIABLES, $key);
            } catch (RuleException $e) {
                $problems[] = $e->getMessage();
                continue;
            }
            // La dernière valeur l'emporte.
            $values[$key] = $value;
        }

        $methods = array_values(array_filter(self::METHOD_KEYS, static fn (string $key): bool => isset($values[$key])));
        if (\count($methods) > 1) {
            $problems[] = \sprintf('Deux méthodes dans le même barème : « %s ».', implode(' » et « ', $methods));
        }

        return [$values, $problems];
    }

    /**
     * Découpe aux virgules qui ne sont pas entre parenthèses.
     *
     * @return list<string>
     */
    private static function split(string $text): array
    {
        $parts = [];
        $depth = 0;
        $current = '';
        foreach (str_split($text) as $char) {
            if ('(' === $char) {
                ++$depth;
            } elseif (')' === $char && $depth > 0) {
                --$depth;
            } elseif (',' === $char && 0 === $depth) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;

        return $parts;
    }
}
