<?php

declare(strict_types=1);

namespace App\Twig;

use App\Account\Plan\AccountPlan;
use App\Account\Plan\AccountPlans;
use App\Entity\User;
use Twig\Attribute\AsTwigFunction;

/**
 * account_plan(user) : l'offre du compte, pour la barre du haut et l'écran Compte.
 */
final readonly class PlanExtension
{
    public function __construct(private AccountPlans $plans)
    {
    }

    #[AsTwigFunction('account_plan')]
    public function accountPlan(User $user): AccountPlan
    {
        return $this->plans->for($user);
    }
}
