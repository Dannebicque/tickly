<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse la connexion d'un compte suspendu.
 *
 * Vérifié après le mot de passe : sans le bon mot de passe, un compte suspendu
 * répond comme les autres (on ne révèle pas son état).
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && $user->isSuspended()) {
            $exception = new AccountSuspendedException();
            $exception->setUser($user);

            throw $exception;
        }
    }
}
