<?php

declare(strict_types=1);

namespace App\Mail;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

/**
 * Expéditeur et adresse de réponse de tous les e-mails, au même endroit (MailIdentity),
 * pour qu'aucun envoi ne les oublie.
 */
final readonly class MailEnvelopeSubscriber
{
    public function __construct(private MailIdentity $identity)
    {
    }

    #[AsEventListener]
    public function __invoke(MessageEvent $event): void
    {
        $message = $event->getMessage();
        if (!$message instanceof Email) {
            return;
        }
        self::apply($message, $this->identity);
    }

    public static function apply(Email $email, MailIdentity $identity): void
    {
        if ([] === $email->getFrom()) {
            $email->from($identity->sender());
        }
        $replyTo = $identity->replyTo();
        if (null !== $replyTo && [] === $email->getReplyTo()) {
            $email->replyTo($replyTo);
        }
    }
}
