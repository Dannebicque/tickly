<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Points d'une question et leur raison, avec les codes d'AMC.
 */
final readonly class AmcScore
{
    /** Calcul ordinaire. */
    public const string NORMAL = '';
    /** Aucune case cochée : valeur v. */
    public const string BLANK = 'V';
    /** Réponses incohérentes (plusieurs cases à une question à réponse unique, INVALID, requires) : valeur e. */
    public const string INCOHERENT = 'E';
    /** Plancher p ou plafond P atteint. */
    public const string FLOOR = 'P';
    /** Valeur imposée par force, bforce ou mforce. */
    public const string FORCED = 'F';

    public function __construct(
        public float $points,
        public string $why = self::NORMAL,
    ) {
    }
}
