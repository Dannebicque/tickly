<?php

declare(strict_types=1);

namespace App\Account\Plan;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Point d'extension : une source d'offre complète. Le cœur fournit l'accès offert par un
 * super-admin ; l'offre hébergée pourra ajouter l'abonnement sans que le cœur dépende d'elle.
 */
#[AutoconfigureTag]
interface PlanProviderInterface
{
    /** L'offre complète que cette source donne au compte, ou null. */
    public function planFor(User $user): ?AccountPlan;
}
