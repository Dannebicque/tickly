<?php

declare(strict_types=1);

namespace App\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/**
 * Qui écrit, et les mentions du pied de chaque e-mail : expéditeur, adresse de réponse,
 * éditeur du service, contact, hébergeur, confidentialité, mentions légales. Les pages Confidentialité
 * et Mentions légales (App\Controller\LegalController) lisent les mêmes valeurs.
 *
 * Tout vient des variables d'environnement (voir .env et docs/e-mails.md). Une valeur vide
 * retire la ligne correspondante : rien n'est inventé. Disponible dans Twig sous `mail_identity`.
 */
final readonly class MailIdentity
{
    public function __construct(
        #[Autowire('%env(MAILER_SENDER)%')]
        private string $sender,
        #[Autowire('%env(default::MAILER_REPLY_TO)%')]
        private ?string $replyTo = null,
        #[Autowire('%env(default::TICKLY_PUBLISHER_NAME)%')]
        private ?string $publisherName = null,
        #[Autowire('%env(default::TICKLY_PUBLISHER_ADDRESS)%')]
        private ?string $publisherAddress = null,
        #[Autowire('%env(default::TICKLY_SUPPORT_EMAIL)%')]
        private ?string $supportEmail = null,
        #[Autowire('%env(default::TICKLY_PRIVACY_URL)%')]
        private ?string $privacyUrl = null,
        #[Autowire('%env(default::TICKLY_LEGAL_URL)%')]
        private ?string $legalUrl = null,
        #[Autowire('%env(default::TICKLY_HOSTING)%')]
        private ?string $hosting = null,
    ) {
    }

    public function sender(): Address
    {
        return Address::create($this->sender);
    }

    public function replyTo(): ?Address
    {
        return self::filled($this->replyTo) ? Address::create((string) $this->replyTo) : null;
    }

    public function publisherName(): ?string
    {
        return self::clean($this->publisherName);
    }

    public function publisherAddress(): ?string
    {
        return self::clean($this->publisherAddress);
    }

    public function supportEmail(): ?string
    {
        return self::clean($this->supportEmail);
    }

    /** Hébergeur : nom, adresse et téléphone, en une ligne. */
    public function hosting(): ?string
    {
        return self::clean($this->hosting);
    }

    /** Politique de confidentialité tenue ailleurs ; null : la page de Tickly (app_privacy). */
    public function privacyUrl(): ?string
    {
        return self::clean($this->privacyUrl);
    }

    /** Mentions légales tenues ailleurs ; null : la page de Tickly (app_legal). */
    public function legalUrl(): ?string
    {
        return self::clean($this->legalUrl);
    }

    /**
     * Les mentions encore vides, à renseigner avant la mise en production.
     *
     * @return list<string> noms des variables d'environnement
     */
    public function missing(): array
    {
        return array_keys(array_filter([
            'MAILER_REPLY_TO' => null === $this->replyTo(),
            'TICKLY_PUBLISHER_NAME' => null === $this->publisherName(),
            'TICKLY_PUBLISHER_ADDRESS' => null === $this->publisherAddress(),
            'TICKLY_SUPPORT_EMAIL' => null === $this->supportEmail(),
            'TICKLY_HOSTING' => null === $this->hosting(),
        ]));
    }

    private static function clean(?string $value): ?string
    {
        return self::filled($value) ? trim((string) $value) : null;
    }

    private static function filled(?string $value): bool
    {
        return null !== $value && '' !== trim($value);
    }
}
