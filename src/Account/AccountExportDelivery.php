<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use App\Mail\TicklyEmail;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Remet les données d'un compte à la personne elle-même, par un lien envoyé à son adresse.
 *
 * Utilisé par l'administration (demande RGPD, avant une suppression) : l'administrateur ne voit
 * ni le lien ni l'archive. Le fichier porte un nom tiré au hasard, le lien est signé et vaut
 * 7 jours ; une tâche de nuit efface les archives plus anciennes. Le lien reste valable si le
 * compte est supprimé entre-temps : c'est le but.
 */
final readonly class AccountExportDelivery
{
    public const int LIFETIME_DAYS = 7;

    private const string TOKEN_PATTERN = '/^[a-f0-9]{32}$/';

    public function __construct(
        private AccountExport $export,
        private UriSigner $signer,
        private UrlGeneratorInterface $urls,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%app.exports_dir%')]
        private string $exportsDir,
    ) {
    }

    /**
     * Prépare l'archive et l'envoie par e-mail. Faux si l'e-mail n'est pas parti
     * (l'archive est alors retirée : personne d'autre ne doit pouvoir l'obtenir).
     */
    public function send(User $user, \DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        (new Filesystem())->mkdir($this->exportsDir);
        $token = bin2hex(random_bytes(16));
        $path = $this->exportsDir.'/'.$token.'.zip';
        $this->export->write($user, $path, $now);

        try {
            $this->mailer->send($this->email($user, $this->link($token, $now), $now));
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Lien vers les données non envoyé à {email} : {error}', ['email' => $user->getEmail(), 'error' => $e->getMessage()]);
            (new Filesystem())->remove($path);

            return false;
        }

        return true;
    }

    /** L'e-mail qui porte le lien (aussi pour la prévisualisation). */
    public function email(User $user, string $link, \DateTimeImmutable $now = new \DateTimeImmutable()): TemplatedEmail
    {
        return TicklyEmail::transactional(
            new Address($user->getEmail(), $user->getDisplayName()),
            'Vos données Tickly sont prêtes',
            'account_export',
            ['user' => $user, 'link' => $link, 'until' => $now->modify(\sprintf('+%d days', self::LIFETIME_DAYS))],
        );
    }

    /** Chemin de l'archive, ou null si le jeton est invalide ou l'archive effacée. */
    public function path(string $token): ?string
    {
        if (!preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }
        $path = $this->exportsDir.'/'.$token.'.zip';

        return is_file($path) ? $path : null;
    }

    /** Efface les archives de plus de 7 jours. Rend leur nombre. */
    public function purge(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $limit = $now->modify(\sprintf('-%d days', self::LIFETIME_DAYS))->getTimestamp();
        $removed = 0;
        foreach (glob($this->exportsDir.'/*.zip') ?: [] as $file) {
            if ((int) filemtime($file) < $limit) {
                (new Filesystem())->remove($file);
                ++$removed;
            }
        }

        return $removed;
    }

    private function link(string $token, \DateTimeImmutable $now): string
    {
        $url = $this->urls->generate('app_account_export_download', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->signer->sign($url, $now->modify(\sprintf('+%d days', self::LIFETIME_DAYS)));
    }
}
