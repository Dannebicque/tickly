<?php

declare(strict_types=1);

namespace App\Account;

use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Freine les inscriptions en masse : par connexion (adresse IP) et par heure, puis pour toute l'instance sur 24 heures.
 *
 * Seuls les comptes sur le point d'être créés comptent : une erreur de saisie ne coûte rien. Un établissement
 * sort souvent par une seule adresse IP, d'où un seuil qui laisse passer une salle de formation.
 * Réglages : TICKLY_REGISTRATIONS_PER_HOUR et TICKLY_REGISTRATIONS_PER_DAY, 0 = pas de limite.
 */
final readonly class RegistrationLimit
{
    public function __construct(
        private RateLimiterFactoryInterface $registrationLimiter,
        private UserRepository $users,
        private LoggerInterface $logger,
        #[Autowire('%env(int:TICKLY_REGISTRATIONS_PER_HOUR)%')]
        private int $perHour,
        #[Autowire('%env(int:TICKLY_REGISTRATIONS_PER_DAY)%')]
        private int $perDay,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    /** Compte une inscription depuis cette adresse IP. Renvoie l'explication à afficher si elle est refusée, sinon null. */
    public function refuse(?string $ip): ?string
    {
        if ($this->isDayFull()) {
            $this->logger->error('Inscription refusée : la limite de {limit} comptes en 24 heures est atteinte.', ['limit' => $this->perDay]);

            return 'Trop de comptes ont été créés aujourd\'hui : les inscriptions sont en pause. Réessayez demain.';
        }
        if ($this->perHour <= 0 || null === $ip) {
            return null;
        }

        $limit = $this->registrationLimiter->create($this->key($ip))->consume();
        if ($limit->isAccepted()) {
            return null;
        }
        $minutes = max(1, (int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / 60));

        return \sprintf('Trop de comptes viennent d\'être créés depuis votre connexion internet, peut-être partagée avec votre établissement. Réessayez dans %d minute%s.', $minutes, $minutes > 1 ? 's' : '');
    }

    /** Comptes créés sur l'instance ces dernières 24 heures. */
    public function lastDay(): int
    {
        return $this->users->countCreatedSince(new \DateTimeImmutable('-24 hours'));
    }

    /** Limite sur 24 heures, null : pas de limite. */
    public function dailyLimit(): ?int
    {
        return $this->perDay > 0 ? $this->perDay : null;
    }

    public function isDayFull(): bool
    {
        return $this->perDay > 0 && $this->lastDay() >= $this->perDay;
    }

    /**
     * Empreinte de l'adresse IP : l'adresse elle-même n'est pas enregistrée. En IPv6, un abonné reçoit
     * tout un réseau /64 : ses adresses comptent ensemble.
     */
    private function key(string $ip): string
    {
        return hash_hmac('sha256', IpUtils::anonymize($ip, 0, 8), $this->secret);
    }
}
