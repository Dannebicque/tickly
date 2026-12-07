<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Barème illisible ou impossible à calculer. Le message s'adresse à l'enseignant.
 */
final class ScoringException extends \RuntimeException
{
}
