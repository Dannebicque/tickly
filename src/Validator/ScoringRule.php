<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Barème détaillé (« juste=2, faux=-0.5 ») : réglages connus et valeurs lisibles (docs/specs/bareme.md).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class ScoringRule extends Constraint
{
    public string $message = 'Barème illisible : {{ problem }}';
}
