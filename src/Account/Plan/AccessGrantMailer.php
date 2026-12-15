<?php

declare(strict_types=1);

namespace App\Account\Plan;

use App\Entity\AccessGrant;
use App\Retention\ScanRetention;
use App\Twig\FormatExtension;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * E-mails de l'accès complet offert : à l'octroi, et un rappel avant l'échéance.
 * Seulement si l'octroi le demande (case « Prévenir par e-mail », cochée par défaut).
 */
final readonly class AccessGrantMailer
{
    /** Rappel envoyé ce nombre de jours avant le dernier jour, comme pour les scans. */
    public const int REMINDER_DAYS = ScanRetention::WARNING_DAYS;

    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_SENDER)%')]
        private string $sender,
    ) {
    }

    /** E-mail d'octroi. Faux si l'envoi a échoué (l'accès reste accordé). */
    public function sendGranted(AccessGrant $grant): bool
    {
        return $this->send($grant, 'Tickly : un accès complet vous est offert', 'access_granted');
    }

    /** Rappel d'échéance. Faux si l'envoi a échoué (il repartira demain). */
    public function sendReminder(AccessGrant $grant): bool
    {
        \assert(null !== $grant->getExpiresOn());

        return $this->send($grant, 'Tickly : votre accès complet prend fin le '.(new FormatExtension())->frDate($grant->getExpiresOn()), 'access_reminder');
    }

    private function send(AccessGrant $grant, string $subject, string $template): bool
    {
        $user = $grant->getUser();
        try {
            $this->mailer->send((new TemplatedEmail())
                ->from(Address::create($this->sender))
                ->to(new Address($user->getEmail(), $user->getDisplayName()))
                ->subject($subject)
                ->htmlTemplate("email/$template.html.twig")
                ->textTemplate("email/$template.txt.twig")
                ->context(['user' => $user, 'grant' => $grant]));
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('E-mail d\'accès complet non envoyé à {email} : {error}', ['email' => $user->getEmail(), 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }
}
