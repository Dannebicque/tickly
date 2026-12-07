<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Note finale d'une copie à partir de son total de points (spécification, § 10).
 */
final readonly class FinalMark
{
    public const string NEAREST = 'n';
    public const string DOWN = 'i';
    public const string UP = 's';

    /**
     * @param float      $max        note maximale ; 0 : la note est le total des points
     * @param float      $step       grain : la note en est un multiple, à partir de $start
     * @param string     $rounding   n (au plus proche), i (à l'inférieur), s (au supérieur)
     * @param bool       $ceiling    la note ne dépasse pas $max
     * @param float|null $floor      note minimale ; null : pas de minimum
     * @param float      $start      note d'une copie à 0 point
     * @param float|null $sufficient total de points qui donne la note maximale ; null : le total du sujet
     * @param int        $allowEmpty nombre de questions laissées vides retirées du calcul
     */
    public function __construct(
        public float $max = 20.0,
        public float $step = 0.25,
        public string $rounding = self::NEAREST,
        public bool $ceiling = true,
        public ?float $floor = 0.0,
        public float $start = 0.0,
        public ?float $sufficient = null,
        public int $allowEmpty = 0,
    ) {
        if (!\in_array($rounding, [self::NEAREST, self::DOWN, self::UP], true)) {
            throw new RuleException(\sprintf('Arrondi inconnu : « %s ».', $rounding));
        }
        if ($step <= 0) {
            throw new RuleException('Le grain de la note doit être positif.');
        }
    }

    /**
     * @param float $total     points de l'élève aux questions gardées
     * @param float $maxPoints somme des maximums des questions gardées
     */
    public function mark(float $total, float $maxPoints): float
    {
        $reference = $this->sufficient ?? $maxPoints;
        if ($reference <= 0) {
            return round($total, 2) + 0.0;
        }

        if ($this->max > 0) {
            $mark = $this->toStep(($this->max - $this->start) * $total / $reference) + $this->start;
        } else {
            $mark = $this->toStep($total);
        }

        if ($this->ceiling && $this->max > 0) {
            $mark = min($mark, $this->max);
        }
        if (null !== $this->floor) {
            $mark = max($mark, $this->floor);
        }

        return round($mark, 4) + 0.0;
    }

    /**
     * Note « sur » combien, pour l'affichage.
     */
    public function scale(float $maxPoints): float
    {
        return $this->max > 0 ? $this->max : ($this->sufficient ?? $maxPoints);
    }

    /**
     * Index des questions gardées : retire jusqu'à $allowEmpty questions vides, celles qui valent le plus d'abord
     * (à maximum égal, dans l'ordre du sujet).
     *
     * @param array<int, bool>  $emptyFlags question laissée vide (motif « vide »), par index
     * @param array<int, float> $maxima     maximum de chaque question, par index
     *
     * @return list<int>
     */
    public static function keep(array $emptyFlags, array $maxima, int $allowEmpty): array
    {
        $indexes = array_keys($maxima + $emptyFlags);
        sort($indexes);
        $empty = array_values(array_filter($indexes, static fn (int $i): bool => $emptyFlags[$i] ?? false));
        // usort est stable depuis PHP 8 : à maximum égal, l'ordre du sujet est gardé.
        usort($empty, static fn (int $a, int $b): int => ($maxima[$b] ?? 0.0) <=> ($maxima[$a] ?? 0.0));
        $removed = \array_slice($empty, 0, max(0, $allowEmpty));

        return array_values(array_diff($indexes, $removed));
    }

    private function toStep(float $value): float
    {
        // Arrondi préalable : 0.3 / 0.1 vaut 2.9999999999999996 en flottant.
        $units = round($value / $this->step, 9);
        $units = match ($this->rounding) {
            self::DOWN => floor($units),
            self::UP => ceil($units),
            default => floor($units + 0.5),
        };

        return $units * $this->step;
    }
}
