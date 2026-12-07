<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Points d'une question selon son barème détaillé (spécification, §§ 3, 4 et 6).
 */
final class QuestionScorer
{
    /**
     * @param list<int> $ticked cases cochées, positions à partir de 0 ; doublons et positions hors limites ignorés
     *
     * @throws RuleException barème illisible
     */
    public function score(QuestionRules $q, array $ticked): Outcome
    {
        $rules = $this->effective($q);
        $answers = $this->answerRules($q);

        try {
            return $this->compute($q, $rules, $answers, $this->normalize($q, $ticked));
        } catch (RuleException $e) {
            return new Outcome(0.0, Outcome::ERROR, $e->getMessage());
        }
    }

    /**
     * Points maximum de la question (§ 6) : `max` s'il est donné, sinon les points de la copie parfaite.
     *
     * @throws RuleException barème illisible ou impossible à calculer
     */
    public function max(QuestionRules $q): float
    {
        $rules = $this->effective($q);
        $answers = $this->answerRules($q);
        $right = array_keys(array_filter($q->correct));

        if (null !== $declared = $rules->get(RuleSet::MAX)) {
            // Variables de la copie parfaite : la bonne réponse (la première) pour une réponse unique.
            $perfect = $q->multiple ? $right : \array_slice($right, 0, 1);

            return self::round(Formula::evaluate($declared, $this->variables($q, $perfect)));
        }

        if ($q->multiple || [] === $q->correct) {
            $candidates = [$q->multiple ? $right : []];
        } else {
            $candidates = array_map(static fn (int $i): array => [$i], array_keys($q->correct));
        }

        return max(array_map(fn (array $candidate): float => $this->compute($q, $rules, $answers, $candidate)->points, $candidates));
    }

    /**
     * Barème effectif de la question (§ 3.1), sans les barèmes de réponse.
     *
     * @throws RuleException un niveau est illisible
     */
    public function effective(QuestionRules $q): RuleSet
    {
        return RuleSet::inherit(array_map(static fn (string $level): RuleSet => RuleSet::parse($level), $q->levels));
    }

    /**
     * @param list<RuleSet> $answers
     * @param list<int>     $ticked
     *
     * @throws RuleException calcul impossible
     */
    private function compute(QuestionRules $q, RuleSet $rules, array $answers, array $ticked): Outcome
    {
        $variables = $this->variables($q, $ticked);
        $value = static fn (RuleSet $set, string $key, float $default): float => null === ($text = $set->get($key)) ? $default : Formula::evaluate($text, $variables);
        $method = $rules->method();

        if ([] === $ticked) {
            return new Outcome(self::round($value($rules, RuleSet::BLANK, 0.0)), Outcome::BLANK);
        }

        if (!$q->multiple) {
            if (\count($ticked) > 1) {
                return new Outcome(self::round($value($rules, RuleSet::INCOHERENT, 0.0)), Outcome::INCOHERENT);
            }
            $box = $ticked[0];
            $right = $q->correct[$box];
            $raw = match ($method) {
                RuleSet::FORMULA => $value($rules, RuleSet::FORMULA, 0.0),
                RuleSet::ALL_OR_NOTHING, RuleSet::DEDUCTION => $right ? $value($rules, $method, 0.0) : $value($rules, RuleSet::WRONG, 0.0),
                default => $answers[$box]->has(RuleSet::POINTS)
                    ? $value($answers[$box], RuleSet::POINTS, 0.0)
                    : ($right ? $value($rules, RuleSet::CORRECT, 1.0) : $value($rules, RuleSet::WRONG, 0.0)),
            };
        } else {
            $raw = match ($method) {
                RuleSet::FORMULA => $value($rules, RuleSet::FORMULA, 0.0),
                RuleSet::ALL_OR_NOTHING => 0.0 == $variables['ERREURS'] ? $value($rules, RuleSet::ALL_OR_NOTHING, 0.0) : 0.0,
                RuleSet::DEDUCTION => $value($rules, RuleSet::DEDUCTION, 0.0) - $value($rules, RuleSet::PER_ERROR, 1.0) * $variables['ERREURS'],
                default => $this->perBox($q, $rules, $answers, $ticked, $value),
            };
        }

        $result = self::round($raw + $value($rules, RuleSet::OFFSET, 0.0));
        $reason = Outcome::NORMAL;
        $floor = $rules->has(RuleSet::FLOOR) || RuleSet::DEDUCTION === $method ? $value($rules, RuleSet::FLOOR, 0.0) : null;
        $ceiling = $rules->has(RuleSet::CEILING) ? $value($rules, RuleSet::CEILING, 0.0) : null;
        if (null !== $floor && $result < self::round($floor)) {
            $result = self::round($floor);
            $reason = Outcome::CLIPPED;
        }
        if (null !== $ceiling && $result > self::round($ceiling)) {
            $result = self::round($ceiling);
            $reason = Outcome::CLIPPED;
        }

        return new Outcome($result, $reason);
    }

    /**
     * Méthode « par case » d'une question à plusieurs réponses.
     *
     * @param list<RuleSet>                           $answers
     * @param list<int>                               $ticked
     * @param \Closure(RuleSet, string, float): float $value
     */
    private function perBox(QuestionRules $q, RuleSet $rules, array $answers, array $ticked, \Closure $value): float
    {
        $sum = 0.0;
        foreach ($q->correct as $box => $right) {
            $key = $right === \in_array($box, $ticked, true) ? RuleSet::CORRECT : RuleSet::WRONG;
            $default = RuleSet::CORRECT === $key ? 1.0 : 0.0;
            $sum += $answers[$box]->has($key) ? $value($answers[$box], $key, $default) : $value($rules, $key, $default);
        }

        return $sum;
    }

    /**
     * @param list<int> $ticked
     *
     * @return array<string, float>
     */
    private function variables(QuestionRules $q, array $ticked): array
    {
        $expected = \count(array_filter($q->correct));
        $good = \count(array_filter($ticked, static fn (int $box): bool => $q->correct[$box]));
        $bad = \count($ticked) - $good;
        $forgotten = $expected - $good;

        return [
            'CASES' => (float) \count($q->correct),
            'ATTENDUES' => (float) $expected,
            'COCHEES' => (float) \count($ticked),
            'BONNES' => (float) $good,
            'MAUVAISES' => (float) $bad,
            'OUBLIEES' => (float) $forgotten,
            'ERREURS' => (float) ($bad + $forgotten),
            'POINTS' => $q->points,
            'UNIQUE' => $q->multiple ? 0.0 : 1.0,
        ];
    }

    /**
     * Barèmes de réponse lus, un par case.
     *
     * @return list<RuleSet>
     *
     * @throws RuleException
     */
    private function answerRules(QuestionRules $q): array
    {
        if ([] === $q->answerRules) {
            return array_fill(0, \count($q->correct), RuleSet::empty());
        }
        if (\count($q->answerRules) !== \count($q->correct)) {
            throw new RuleException('Le nombre de barèmes de réponse ne correspond pas au nombre de réponses.');
        }

        $sets = [];
        foreach ($q->answerRules as $text) {
            $set = RuleSet::parse($text, true);
            if ($q->multiple && $set->has(RuleSet::POINTS)) {
                throw new RuleException('« points » ne s\'emploie que pour une question à réponse unique : utilisez « juste » et « faux ».');
            }
            if (!$q->multiple && ($set->has(RuleSet::CORRECT) || $set->has(RuleSet::WRONG))) {
                throw new RuleException('« juste » et « faux » ne s\'emploient pas pour une réponse de question à réponse unique : utilisez « points ».');
            }
            $sets[] = $set;
        }

        return $sets;
    }

    /**
     * @param list<int> $ticked
     *
     * @return list<int>
     */
    private function normalize(QuestionRules $q, array $ticked): array
    {
        $count = \count($q->correct);
        $boxes = array_values(array_unique(array_filter($ticked, static fn (int $box): bool => $box >= 0 && $box < $count)));
        sort($boxes);

        return $boxes;
    }

    private static function round(float $points): float
    {
        return round($points, 4) + 0.0;
    }
}
