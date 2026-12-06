<?php

declare(strict_types=1);

namespace App\Exam;

/** Gabarit d'impression de la copie. */
enum PaperTemplate: string
{
    case Standard = 'standard';
    /** Grands caractères : la mise en page change, pas la correction. */
    case Large = 'big';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard',
            self::Large => 'Grands caractères',
        };
    }
}
