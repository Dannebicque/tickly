<?php

declare(strict_types=1);

namespace App\Account\Plan;

/**
 * Offre d'un compte. Complète : pas de limite de sujets (décision du 15 décembre 2026).
 */
enum Plan: string
{
    case Free = 'gratuit';
    case Full = 'complet';
}
