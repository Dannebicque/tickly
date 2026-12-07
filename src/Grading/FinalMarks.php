<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Scoring;
use App\Exam\FinalGrade;
use App\Grading\Rules\FinalMark;

/**
 * Réglages de la note finale d'une épreuve (docs/specs/bareme.md, § 10) : règles simples ou réglage détaillé.
 */
final class FinalMarks
{
    public static function of(Scoring $scoring): FinalMark
    {
        return match ($scoring->finalGrade) {
            FinalGrade::OutOf20Quarter => new FinalMark(20.0, 0.25),
            FinalGrade::OutOf20Half => new FinalMark(20.0, 0.5),
            FinalGrade::RawPoints => new FinalMark(0.0, 0.01),
            FinalGrade::Detailed => new FinalMark(
                $scoring->markMax,
                $scoring->markStep > 0 ? $scoring->markStep : 0.01,
                $scoring->markRounding->value,
                $scoring->markCeiling,
                $scoring->markFloor,
                $scoring->markNull,
                $scoring->markSufficient,
                $scoring->markAllowEmpty,
            ),
        };
    }
}
