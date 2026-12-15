<?php

declare(strict_types=1);

namespace App\Mail;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/**
 * Point de départ de tout e-mail envoyé par Tickly : gabarit HTML et texte du même nom
 * (templates/email/<nom>.html.twig et .txt.twig, qui étendent email/base.*), destinataire
 * et objet. L'expéditeur et l'adresse de réponse sont ajoutés à l'envoi (MailEnvelopeSubscriber).
 *
 * Deux sortes d'e-mails :
 * - transactionnel : suite d'une action sur le compte (lien, avis, échéance). Pas de désinscription,
 *   le pied dit pourquoi ;
 * - information : nouveautés, lettres. Lien de désinscription obligatoire, visible et en en-tête
 *   List-Unsubscribe (désinscription en un clic, RFC 8058).
 */
final class TicklyEmail
{
    public const string CATEGORY_TRANSACTIONAL = 'transactional';
    public const string CATEGORY_INFORMATION = 'information';

    /** @param array<string, mixed> $context */
    public static function transactional(Address $to, string $subject, string $template, array $context = []): TemplatedEmail
    {
        return self::create($to, $subject, $template, [...$context, 'category' => self::CATEGORY_TRANSACTIONAL]);
    }

    /** @param array<string, mixed> $context */
    public static function information(Address $to, string $subject, string $template, string $unsubscribeUrl, array $context = []): TemplatedEmail
    {
        if (!str_starts_with($unsubscribeUrl, 'https://') && !str_starts_with($unsubscribeUrl, 'http://')) {
            throw new \InvalidArgumentException('Un e-mail d\'information a besoin d\'un lien de désinscription absolu.');
        }
        $email = self::create($to, $subject, $template, [...$context, 'category' => self::CATEGORY_INFORMATION, 'unsubscribe_url' => $unsubscribeUrl]);
        $email->getHeaders()
            ->addTextHeader('List-Unsubscribe', '<'.$unsubscribeUrl.'>')
            ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

        return $email;
    }

    /** @param array<string, mixed> $context */
    private static function create(Address $to, string $subject, string $template, array $context): TemplatedEmail
    {
        $email = (new TemplatedEmail())
            ->to($to)
            ->subject($subject)
            ->htmlTemplate("email/$template.html.twig")
            ->textTemplate("email/$template.txt.twig")
            ->locale('fr')
            ->context($context);
        // Message automatique : pas de réponse d'absence en retour (RFC 3834, Exchange)
        $email->getHeaders()
            ->addTextHeader('Auto-Submitted', 'auto-generated')
            ->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');

        return $email;
    }
}
