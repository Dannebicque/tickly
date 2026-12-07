<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Points d'une question pour une copie, avec le motif du calcul.
 */
final readonly class Outcome
{
    /** Calcul ordinaire. */
    public const string NORMAL = 'normal';
    /** Aucune case cochée : la valeur « vide ». */
    public const string BLANK = 'vide';
    /** Plusieurs cases cochées à une question à réponse unique : la valeur « incoherent ». */
    public const string INCOHERENT = 'incoherent';
    /** Le plancher ou le plafond a changé le résultat. */
    public const string CLIPPED = 'borne';
    /** Barème impossible à calculer pour cette copie : 0 point, voir $error. */
    public const string ERROR = 'erreur';

    public function __construct(
        public float $points,
        public string $reason = self::NORMAL,
        public ?string $error = null,
    ) {
    }
}
