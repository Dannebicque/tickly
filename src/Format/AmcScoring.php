<?php

declare(strict_types=1);

namespace App\Format;

use App\Grading\Rules\RuleSet;

/**
 * Traduction des barèmes entre la syntaxe d'Auto Multiple Choice et celle de Tickly (docs/specs/bareme.md, § 8).
 *
 * Seuls les réglages qui ont un équivalent sont traduits ; les autres sont laissés de côté avec un message.
 */
final class AmcScoring
{
    /** Réglages d'une question, AMC → Tickly. */
    private const array QUESTION_KEYS = [
        'b' => RuleSet::CORRECT,
        'm' => RuleSet::WRONG,
        'v' => RuleSet::BLANK,
        'e' => RuleSet::INCOHERENT,
        'd' => RuleSet::OFFSET,
        'p' => RuleSet::FLOOR,
        'P' => RuleSet::CEILING,
        'MAX' => RuleSet::MAX,
        'mz' => RuleSet::ALL_OR_NOTHING,
        'haut' => RuleSet::DEDUCTION,
        'formula' => RuleSet::FORMULA,
    ];

    /** Variables AMC → expressions Tickly. */
    private const array TO_TICKLY = [
        'N' => 'CASES',
        'NB' => 'BONNES',
        'NM' => 'MAUVAISES',
        'NBC' => 'ATTENDUES',
        'NMC' => '(CASES-ATTENDUES)',
        'IS' => 'UNIQUE',
        'IMULT' => '(1-UNIQUE)',
    ];

    /** Variables Tickly → expressions AMC. */
    private const array TO_AMC = [
        'CASES' => 'N',
        'BONNES' => 'NB',
        'MAUVAISES' => 'NM',
        'ATTENDUES' => 'NBC',
        'UNIQUE' => 'IS',
        'OUBLIEES' => '(NBC-NB)',
        'ERREURS' => '(NBC-NB+NM)',
        'COCHEES' => '(NB+NM)',
    ];

    /** Réglages d'AMC sans équivalent, nommés dans le message. */
    private const string UNSUPPORTED = '/^(set\.?|setglobal\.?|default\.|requires\.|force$|bforce$|mforce$|auto$)/';

    /**
     * Barème AMC → barème Tickly.
     *
     * @param bool $answer barème d'une réponse
     * @param bool $single la question est à réponse unique
     *
     * @return array{0: string, 1: list<string>} le barème traduit et les réglages laissés de côté
     */
    public static function toTickly(string $amc, bool $answer = false, bool $single = false): array
    {
        $out = [];
        $skipped = [];
        foreach (self::split($amc) as $part) {
            if (!str_contains($part, '=')) {
                // Valeur seule d'une réponse : ses points quand elle est cochée
                if ($answer && $single && is_numeric($part)) {
                    $out[RuleSet::POINTS] = $part;
                } else {
                    $skipped[] = \sprintf('« %s » non repris.', $part);
                }
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $part, 2));
            $value = self::unquote($value);
            if (1 === preg_match(self::UNSUPPORTED, $key)) {
                $skipped[] = \sprintf('« %s » n\'a pas d\'équivalent dans Tickly.', $key);
                continue;
            }
            $target = self::QUESTION_KEYS[$key] ?? null;
            if ($answer) {
                $target = match ($key) {
                    'b' => $single ? RuleSet::POINTS : RuleSet::CORRECT,
                    'm' => $single ? null : RuleSet::WRONG,
                    default => null,
                };
            }
            $expression = null === $target ? null : self::expression($value, self::TO_TICKLY, ['int' => 'ent'], '**', '^');
            if (null === $target || null === $expression || [] !== RuleSet::problems($target.'='.$expression, $answer)) {
                $skipped[] = \sprintf('« %s » non repris.', $part);
                continue;
            }
            if (\in_array($target, RuleSet::METHOD_KEYS, true)) {
                // Une seule méthode par barème dans Tickly : la dernière l'emporte
                foreach (array_intersect(array_keys($out), RuleSet::METHOD_KEYS) as $other) {
                    $skipped[] = \sprintf('« %s=%s » remplacé par « %s ».', $other, $out[$other], $part);
                    unset($out[$other]);
                }
            }
            unset($out[$target]);
            $out[$target] = $expression;
        }

        return [self::text($out), $skipped];
    }

    /**
     * Barème Tickly → barème AMC.
     *
     * @param RuleSet $rules  barème effectif d'une question, ou barème d'une réponse
     * @param float   $points points de la question (variable POINTS)
     *
     * @return array{0: string, 1: list<string>} le barème traduit et les réglages laissés de côté
     */
    public static function toAmc(RuleSet $rules, bool $single, float $points, bool $answer = false): array
    {
        $variables = self::TO_AMC + ['POINTS' => self::number($points)];
        $out = [];
        $skipped = [];
        $add = static function (string $amcKey, string $key, ?string $value = null) use (&$out, &$skipped, $rules, $variables): void {
            $value ??= $rules->get($key);
            if (null === $value) {
                return;
            }
            $expression = self::expression($value, $variables, ['ent' => 'int'], '^', '**');
            if (null === $expression) {
                $skipped[] = \sprintf('« %s=%s » non exporté.', $key, $value);

                return;
            }
            $out[$amcKey] = 'formula' === $amcKey ? '"'.$expression.'"' : $expression;
        };

        if ($answer) {
            $single ? $add('b', RuleSet::POINTS) : $add('b', RuleSet::CORRECT);
            if (!$single) {
                $add('m', RuleSet::WRONG);
            }

            return [self::text($out, ','), $skipped];
        }

        $method = $rules->method();
        if (null === $method || $single) {
            $add('b', RuleSet::CORRECT, RuleSet::ALL_OR_NOTHING === $method || RuleSet::DEDUCTION === $method ? $rules->get($method) : null);
            $add('m', RuleSet::WRONG);
        }
        if ($single && RuleSet::FORMULA === $method) {
            $out = [];
            $add('formula', RuleSet::FORMULA);
        }
        if (!$single) {
            match ($method) {
                RuleSet::ALL_OR_NOTHING => $add('mz', RuleSet::ALL_OR_NOTHING),
                RuleSet::FORMULA => $add('formula', RuleSet::FORMULA),
                RuleSet::DEDUCTION => self::deduction($rules, $add),
                default => null,
            };
        }
        $add('v', RuleSet::BLANK);
        $add('e', RuleSet::INCOHERENT);
        $add('d', RuleSet::OFFSET);
        $add('p', RuleSet::FLOOR);
        $add('P', RuleSet::CEILING);
        $add('MAX', RuleSet::MAX);

        return [self::text($out, ','), $skipped];
    }

    /** @param \Closure(string, string, ?string=): void $add */
    private static function deduction(RuleSet $rules, \Closure $add): void
    {
        $perError = $rules->get(RuleSet::PER_ERROR);
        if (null === $perError || '1' === trim($perError)) {
            $add('haut', RuleSet::DEDUCTION);

            return;
        }
        // Pas d'équivalent direct : une formule, avec le plancher à 0 de « retrait »
        $add('formula', RuleSet::FORMULA, '('.$rules->get(RuleSet::DEDUCTION).')-('.$perError.')*ERREURS');
        if (null === $rules->get(RuleSet::FLOOR)) {
            $add('p', RuleSet::FLOOR, '0');
        }
    }

    /**
     * Renomme les variables et fonctions d'une expression ; null si une variable n'a pas d'équivalent.
     *
     * @param array<string, string> $variables
     * @param array<string, string> $functions
     */
    private static function expression(string $value, array $variables, array $functions, string $power, string $newPower): ?string
    {
        $unknown = false;
        $result = preg_replace_callback('/[A-Za-z_][A-Za-z0-9_.]*/', static function (array $m) use ($variables, $functions, $value, &$unknown): string {
            $name = $m[0][0];
            $offset = $m[0][1];
            $next = ltrim(substr($value, $offset + \strlen($name)));
            if (str_starts_with($next, '(')) {
                return $functions[$name] ?? (\in_array($name, ['min', 'max', 'abs'], true) ? $name : self::fail($unknown, $name));
            }

            return $variables[$name] ?? self::fail($unknown, $name);
        }, $value, flags: \PREG_OFFSET_CAPTURE);

        return $unknown || null === $result ? null : trim(str_replace($power, $newPower, $result));
    }

    private static function fail(bool &$unknown, string $name): string
    {
        $unknown = true;

        return $name;
    }

    /**
     * Découpe aux virgules, hors parenthèses et guillemets.
     *
     * @return list<string>
     */
    private static function split(string $text): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $quote = null;
        foreach (mb_str_split($text) as $char) {
            if (null !== $quote) {
                $quote = $char === $quote ? null : $quote;
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif ('(' === $char) {
                ++$depth;
            } elseif (')' === $char) {
                $depth = max(0, $depth - 1);
            } elseif (',' === $char && 0 === $depth) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $parts[] = trim($current);

        return array_values(array_filter($parts, static fn (string $p): bool => '' !== $p));
    }

    private static function unquote(string $value): string
    {
        if (\strlen($value) >= 2 && ('"' === $value[0] || "'" === $value[0]) && $value[-1] === $value[0]) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    /** @param array<string, string> $values */
    private static function text(array $values, string $glue = ', '): string
    {
        return implode($glue, array_map(static fn (string $k, string $v): string => $k.'='.$v, array_keys($values), $values));
    }

    private static function number(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }
}
