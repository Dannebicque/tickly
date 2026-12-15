<?php

declare(strict_types=1);

namespace App\Account\Plan;

use App\Repository\AccessGrantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Chaque nuit : un rappel, une seule fois, aux personnes dont l'accès offert finit dans 14 jours ou moins.
 */
#[AsMessageHandler]
final readonly class RemindExpiringAccessHandler
{
    public function __construct(
        private AccessGrantRepository $grants,
        private AccessGrantMailer $mailer,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RemindExpiringAccess $message): int
    {
        $sent = 0;
        foreach ($this->grants->toRemind(AccessGrantMailer::REMINDER_DAYS) as $grant) {
            if ($grant->getUser()->isSuspended() || !$this->mailer->sendReminder($grant)) {
                continue;
            }
            $grant->markReminderSent();
            $this->entityManager->flush();
            ++$sent;
        }
        $this->logger->info('Accès complets offerts : {sent} rappel(s) d\'échéance envoyé(s).', ['sent' => $sent]);

        return $sent;
    }
}
