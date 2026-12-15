<?php

declare(strict_types=1);

namespace App\Account\Plan;

use App\Entity\AccessGrant;
use App\Mail\TicklyEmail;
use App\Retention\ScanRetention;
use App\Twig\FormatExtension;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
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
    ) {
    }

    /** E-mail d'octroi. Faux si l'envoi a échoué (l'accès reste accordé). */
    public function sendGranted(AccessGrant $grant): bool
    {
        return $this->send($grant, $this->grantedEmail($grant));
    }

    /** Rappel d'échéance. Faux si l'envoi a échoué (il repartira demain). */
    public function sendReminder(AccessGrant $grant): bool
    {
        return $this->send($grant, $this->reminderEmail($grant));
    }

    public function grantedEmail(AccessGrant $grant): TemplatedEmail
    {
        return $this->create($grant, 'Un accès complet à Tickly vous est offert', 'access_granted');
    }

    public function reminderEmail(AccessGrant $grant): TemplatedEmail
    {
        \assert(null !== $grant->getExpiresOn());

        return $this->create($grant, 'Votre accès complet à Tickly prend fin le '.(new FormatExtension())->frDate($grant->getExpiresOn()), 'access_reminder');
    }

    private function create(AccessGrant $grant, string $subject, string $template): TemplatedEmail
    {
        $user = $grant->getUser();

        return TicklyEmail::transactional(new Address($user->getEmail(), $user->getDisplayName()), $subject, $template, ['user' => $user, 'grant' => $grant]);
    }

    private function send(AccessGrant $grant, TemplatedEmail $email): bool
    {
        $user = $grant->getUser();
        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('E-mail d\'accès complet non envoyé à {email} : {error}', ['email' => $user->getEmail(), 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }
}
