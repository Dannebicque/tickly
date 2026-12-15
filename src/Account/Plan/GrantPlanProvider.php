<?php

declare(strict_types=1);

namespace App\Account\Plan;

use App\Entity\User;
use App\Repository\AccessGrantRepository;

/**
 * Offre complète donnée par un accès offert en cours.
 */
final readonly class GrantPlanProvider implements PlanProviderInterface
{
    public function __construct(private AccessGrantRepository $grants)
    {
    }

    public function planFor(User $user): ?AccountPlan
    {
        $grant = $this->grants->activeFor($user);

        return null === $grant ? null : new AccountPlan(Plan::Full, 'Accès complet offert', $grant->getExpiresOn());
    }
}
