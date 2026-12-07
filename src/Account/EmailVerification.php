<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Confirmation de l'adresse e-mail : un lien signé, valable 7 jours, envoyé à l'inscription.
 *
 * Rien n'est enregistré pour le lien : la signature (UriSigner, clé de l'application) porte le compte,
 * l'empreinte de l'adresse et l'expiration. Changer d'adresse rend donc le lien caduc.
 * Le cœur ne bloque rien sans confirmation ; l'offre hébergée peut s'en servir.
 */
final readonly class EmailVerification
{
    public const int LIFETIME_DAYS = 7;

    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urls,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_SENDER)%')]
        private string $sender,
    ) {
    }

    public function send(User $user): bool
    {
        $url = $this->urls->generate('app_email_verify', [
            'id' => $user->getId(),
            'adresse' => self::emailHash($user),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        try {
            $this->mailer->send((new TemplatedEmail())
                ->from(Address::create($this->sender))
                ->to(new Address($user->getEmail(), $user->getDisplayName()))
                ->subject('Confirmez votre adresse e-mail Tickly')
                ->htmlTemplate('email/email_verification.html.twig')
                ->textTemplate('email/email_verification.txt.twig')
                ->context([
                    'user' => $user,
                    'link' => $this->signer->sign($url, new \DateInterval(\sprintf('P%dD', self::LIFETIME_DAYS))),
                    'days' => self::LIFETIME_DAYS,
                ]));
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Lien de confirmation non envoyé à {email} : {error}', ['email' => $user->getEmail(), 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }

    /** Le lien est-il signé, encore valable, et fait pour l'adresse actuelle de ce compte ? */
    public function accepts(Request $request, User $user): bool
    {
        return $this->signer->checkRequest($request)
            && hash_equals(self::emailHash($user), $request->query->getString('adresse'));
    }

    private static function emailHash(User $user): string
    {
        return substr(hash('sha256', $user->getEmail()), 0, 16);
    }
}
