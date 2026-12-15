<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Déconnecte à sa prochaine page un compte suspendu alors qu'il était connecté.
 * Après le pare-feu (priorité 8), qui recharge le compte depuis la base.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 0)]
final readonly class SuspendedSessionGuard
{
    public function __construct(private Security $security)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->isSuspended()) {
            return;
        }
        $response = $this->security->logout(false);
        if (null !== $response) {
            $event->setResponse($response);
        }
    }
}
