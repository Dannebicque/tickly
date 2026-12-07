<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Barème écrit avec la syntaxe d'AMC (« b=2,m=-0.5 ») : réglages connus et valeurs calculables.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class AmcStrategy extends Constraint
{
    public string $message = 'Barème illisible : {{ problem }}';
}
