<?php

declare(strict_types=1);

namespace App\Exam;

/** Calcul de la note finale à partir du total des points. */
enum FinalGrade: string
{
    case OutOf20Quarter = '20-quarter';
    case OutOf20Half = '20-half';
    case RawPoints = 'raw';
    /** Note sur, grain, arrondi, plafond, plancher, SUF… réglés comme dans AMC. */
    case Detailed = 'amc';

    public function label(): string
    {
        return match ($this) {
            self::OutOf20Quarter => 'Sur 20, arrondie au quart de point',
            self::OutOf20Half => 'Sur 20, arrondie au demi-point',
            self::RawPoints => 'Sur le total des points',
            self::Detailed => 'Réglée en détail, comme dans AMC',
        };
    }
}
