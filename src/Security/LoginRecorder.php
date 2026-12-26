<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Note la date de la dernière connexion (liste des inscrits de l'administration).
 */
#[AsEventListener]
final readonly class LoginRecorder
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        // Un appel d'assistant IA (pare-feu « mcp ») n'est pas une connexion de l'enseignant
        if ('main' !== $event->getFirewallName()) {
            return;
        }
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        $user->recordLogin();
        $this->entityManager->flush();
    }
}
