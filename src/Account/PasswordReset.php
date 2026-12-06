<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Mot de passe oublié : un lien à usage unique, valable une heure, envoyé par e-mail.
 *
 * Seule l'empreinte du lien est enregistrée. La réponse à l'écran est la même qu'un compte
 * existe ou non, pour ne pas révéler les adresses inscrites.
 */
final readonly class PasswordReset
{
    public const int LIFETIME_MINUTES = 60;
    /** Une seule demande par adresse dans ce délai, pour ne pas inonder une boîte. */
    private const int RESEND_DELAY_MINUTES = 2;

    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_SENDER)%')]
        private string $sender,
    ) {
    }

    public function request(string $email, \DateTimeImmutable $now = new \DateTimeImmutable()): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            return;
        }
        $expiresAt = $user->getPasswordResetExpiresAt();
        if (null !== $expiresAt && $expiresAt > $now->modify(\sprintf('+%d minutes', self::LIFETIME_MINUTES - self::RESEND_DELAY_MINUTES))) {
            return;
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $user->requestPasswordReset(self::hash($token), $now->modify(\sprintf('+%d minutes', self::LIFETIME_MINUTES)));
        $this->entityManager->flush();

        try {
            $this->mailer->send((new TemplatedEmail())
                ->from(Address::create($this->sender))
                ->to(new Address($user->getEmail(), $user->getDisplayName()))
                ->subject('Choisir un nouveau mot de passe Tickly')
                ->htmlTemplate('email/password_reset.html.twig')
                ->textTemplate('email/password_reset.txt.twig')
                ->context(['user' => $user, 'token' => $token, 'minutes' => self::LIFETIME_MINUTES]));
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Lien de mot de passe non envoyé à {email} : {error}', ['email' => $user->getEmail(), 'error' => $e->getMessage()]);
        }
    }

    /** Le compte que ce lien permet de modifier, s'il est encore valable. */
    public function find(string $token, \DateTimeImmutable $now = new \DateTimeImmutable()): ?User
    {
        if ('' === $token) {
            return null;
        }
        $hash = self::hash($token);
        $user = $this->users->findOneBy(['passwordResetHash' => $hash]);

        return true === $user?->acceptsPasswordReset($hash, $now) ? $user : null;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
