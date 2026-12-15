<?php

declare(strict_types=1);

namespace App\Account\Plan;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Offre d'un compte : la première source qui donne l'offre complète, sinon l'offre gratuite.
 */
final readonly class AccountPlans
{
    /** @param iterable<PlanProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator(PlanProviderInterface::class)]
        private iterable $providers,
    ) {
    }

    public function for(User $user): AccountPlan
    {
        foreach ($this->providers as $provider) {
            if (null !== $plan = $provider->planFor($user)) {
                return $plan;
            }
        }

        return AccountPlan::free();
    }
}
