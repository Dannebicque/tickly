<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Scoring;
use App\Exam\FinalGrade;
use App\Exam\MarkRounding;

/**
 * Passage du total des points à la note, comme AMC-note (Auto Multiple Choice) :
 *
 *   note = (note max − note nulle) × total / total max, ramenée au grain par l'arrondi, plus la note nulle ;
 *   sans note max (0), le total lui-même, au grain ; puis plafond à la note max et plancher à la note minimale.
 *
 * Le total max est la somme des points des questions, ou SUF ; allowempty retire du calcul jusqu'à n questions
 * laissées sans réponse.
 */
final readonly class MarkRule
{
    public function __construct(
        public float $max = 20.0,
        public float $step = 0.25,
        public MarkRounding $rounding = MarkRounding::Nearest,
        public bool $ceiling = true,
        public ?float $floor = 0.0,
        public float $null = 0.0,
        public ?float $sufficient = null,
        public int $allowEmpty = 0,
    ) {
    }

    public static function of(Scoring $scoring): self
    {
        return match ($scoring->finalGrade) {
            FinalGrade::OutOf20Quarter => new self(20.0, 0.25),
            FinalGrade::OutOf20Half => new self(20.0, 0.5),
            FinalGrade::RawPoints => new self(0.0, 0.01),
            FinalGrade::Detailed => new self(
                $scoring->markMax,
                $scoring->markStep,
                $scoring->markRounding,
                $scoring->markCeiling,
                $scoring->markFloor,
                $scoring->markNull,
                $scoring->markSufficient,
                $scoring->markAllowEmpty,
            ),
        };
    }

    /** Note maximale affichée : la note max, ou le total des points (SUF compris) sans note max. */
    public function scale(float $maxPoints): float
    {
        return $this->max > 0 ? $this->max : ($this->sufficient ?? $maxPoints);
    }

    public function mark(float $total, float $maxPoints): float
    {
        $maxPoints = $this->sufficient ?? $maxPoints;
        if ($maxPoints <= 0) {
            return round($total, 2);
        }
        $step = $this->step > 0 ? $this->step : 0.01;
        $x = $this->max > 0 ? ($this->max - $this->null) / $step * $total / $maxPoints : $total / $step;
        $x = $this->rounding->apply($x) * $step + $this->null;

        if ($this->max > 0 && $this->ceiling && ($x - $this->max) * ($this->max - $this->null) > 0) {
            $x = $this->max;
        }
        if (null !== $this->floor && (($this->max <= 0 && $x < $this->floor) || ($this->max > 0 && ($x - $this->floor) * ($this->max - $this->null) < 0))) {
            $x = $this->floor;
        }

        return round($x, 4) + 0.0;
    }
}
