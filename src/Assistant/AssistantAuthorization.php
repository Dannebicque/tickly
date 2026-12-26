<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Entity\AssistantAccess;
use App\Entity\AssistantClient;
use App\Entity\AssistantToken;
use App\Entity\User;
use App\Repository\AssistantAccessRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Accès des assistants IA au compte d'un enseignant : OAuth 2.1 réduit à ce que demande MCP.
 *
 * - Clients publics seulement (aucun secret) : PKCE S256 est obligatoire.
 * - Jetons opaques, dont la base ne garde que l'empreinte : retirer l'accès les coupe tout de suite.
 * - Jeton de renouvellement à usage unique : le revoir plus tard trahit une copie, l'accès est retiré.
 *
 * Voir docs/assistants-ia.md.
 */
final readonly class AssistantAuthorization
{
    /** Seul droit donné : lire ses sujets et proposer des questions. */
    public const string SCOPE = 'sujets';
    private const string CODE_LIFETIME = '+5 minutes';
    /** Réponse perdue en route ou deux demandes au même moment : le même jeton est encore accepté un instant. */
    private const int RENEWAL_GRACE_SECONDS = 60;
    private const int MAX_REDIRECT_URIS = 10;
    /** Un assistant qui s'est présenté sans obtenir d'accès est oublié après ce délai. */
    private const string UNUSED_CLIENT = '-1 day';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AssistantAccessRepository $accesses,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Un assistant se présente (RFC 7591).
     *
     * @param array<mixed> $metadata
     *
     * @throws OAuthError
     */
    public function register(array $metadata): AssistantClient
    {
        $uris = $metadata['redirect_uris'] ?? null;
        if (!\is_array($uris) || [] === $uris || \count($uris) > self::MAX_REDIRECT_URIS) {
            throw new OAuthError('invalid_redirect_uri', \sprintf('redirect_uris : de 1 à %d adresses.', self::MAX_REDIRECT_URIS));
        }
        foreach ($uris as $uri) {
            if (!\is_string($uri) || !RedirectUri::isAllowed($uri)) {
                throw new OAuthError('invalid_redirect_uri', 'Adresse de retour refusée : https, ou http vers localhost.');
            }
        }

        $client = new AssistantClient(self::name($metadata['client_name'] ?? null), array_values(array_unique($uris)));
        $this->entityManager->persist($client);
        $this->entityManager->flush();

        return $client;
    }

    /**
     * Vérifie une demande d'accès avant de la montrer à l'enseignant.
     *
     * @param array<mixed> $parameters
     * @param string       $resource   adresse du serveur MCP de cette instance
     *
     * @throws OAuthError la demande ne peut pas être montrée ; rien n'est renvoyé à l'adresse de retour
     */
    public function authorizationRequest(array $parameters, string $resource): AuthorizationRequest
    {
        $get = static fn (string $key): string => \is_string($parameters[$key] ?? null) ? $parameters[$key] : '';

        $client = '' !== $get('client_id') ? $this->client($get('client_id')) : null;
        if (null === $client) {
            throw new OAuthError('invalid_client', 'Cet assistant n\'est pas connu de Tickly.');
        }
        if (!RedirectUri::matches($get('redirect_uri'), $client->getRedirectUris())) {
            throw new OAuthError('invalid_request', 'L\'adresse de retour n\'est pas celle que l\'assistant a déclarée.');
        }
        if ('code' !== $get('response_type')) {
            throw new OAuthError('unsupported_response_type', 'Seul response_type=code est accepté.');
        }
        if ('S256' !== $get('code_challenge_method') || 1 !== preg_match('/^[A-Za-z0-9_-]{43}$/', $get('code_challenge'))) {
            throw new OAuthError('invalid_request', 'La demande n\'est pas protégée par PKCE (S256).');
        }
        self::checkResource($get('resource'), $resource);

        return new AuthorizationRequest($client, $get('redirect_uri'), $get('code_challenge'), '' !== $get('state') ? $get('state') : null);
    }

    /** L'enseignant accepte : renvoie le code à usage unique à remettre à l'assistant. */
    public function approve(User $user, AuthorizationRequest $request): string
    {
        $code = self::secret();
        $this->entityManager->persist(new AssistantAccess(
            $user,
            $request->client,
            self::hash($code),
            $this->clock->now()->modify(self::CODE_LIFETIME),
            $request->redirectUri,
            $request->codeChallenge,
        ));
        $this->entityManager->flush();

        return $code;
    }

    /**
     * Échange le code contre une première paire de jetons.
     *
     * @throws OAuthError
     */
    public function exchangeCode(string $clientId, string $code, string $redirectUri, string $verifier): IssuedTokens
    {
        return $this->atomically(function () use ($clientId, $code, $redirectUri, $verifier): IssuedTokens|OAuthError {
            $access = $this->accesses->findOneBy(['codeHash' => self::hash($code)]);
            if (null === $access || $access->getClient()->getIdentifier() !== $clientId) {
                return self::invalidGrant();
            }
            $this->entityManager->refresh($access, LockMode::PESSIMISTIC_WRITE);
            if ($access->isActive()) {
                // Code présenté deux fois : l'un des deux l'a volé
                $this->entityManager->remove($access);

                return self::invalidGrant();
            }
            if (!$access->acceptsExchange(self::hash($code), $redirectUri, $verifier, $this->clock->now()) || $access->getUser()->isSuspended()) {
                return self::invalidGrant();
            }

            // Un seul accès par assistant : une nouvelle connexion remplace la précédente
            foreach ($this->accesses->findBy(['user' => $access->getUser(), 'client' => $access->getClient()]) as $previous) {
                if ($previous !== $access) {
                    $this->entityManager->remove($previous);
                }
            }
            $access->activate($this->clock->now());

            return $this->issue($access);
        });
    }

    /**
     * Renouvelle les jetons.
     *
     * @throws OAuthError
     */
    public function renew(string $clientId, string $refreshToken): IssuedTokens
    {
        return $this->atomically(function () use ($clientId, $refreshToken): IssuedTokens|OAuthError {
            $now = $this->clock->now();
            $token = $this->token(TokenKind::Refresh, $refreshToken);
            if (null === $token || $token->getAccess()->getClient()->getIdentifier() !== $clientId) {
                return self::invalidGrant();
            }
            $this->entityManager->refresh($token, LockMode::PESSIMISTIC_WRITE);
            $access = $token->getAccess();
            $renewedAt = $token->getRenewedAt();
            if (null !== $renewedAt && $now->getTimestamp() - $renewedAt->getTimestamp() > self::RENEWAL_GRACE_SECONDS) {
                $this->entityManager->remove($access);

                return self::invalidGrant();
            }
            if ($token->isExpired($now) || $access->getUser()->isSuspended()) {
                return self::invalidGrant();
            }
            $token->markRenewed($now);

            return $this->issue($access);
        });
    }

    /** L'accès ouvert par ce jeton, ou null s'il est inconnu, expiré ou retiré. */
    public function authenticate(string $accessToken): ?AssistantAccess
    {
        $token = $this->token(TokenKind::Access, $accessToken);
        $now = $this->clock->now();
        if (null === $token || $token->isExpired($now)) {
            return null;
        }
        $access = $token->getAccess();
        // Dernière utilisation à la minute près : pas d'écriture à chaque appel
        if (null === $access->getLastUsedAt() || $now->getTimestamp() - $access->getLastUsedAt()->getTimestamp() >= 60) {
            $access->markUsed($now);
            $this->entityManager->flush();
        }

        return $access;
    }

    public function revoke(AssistantAccess $access): void
    {
        $this->entityManager->remove($access);
        $this->entityManager->flush();
    }

    /** Mot de passe changé : tous les assistants devront demander à nouveau l'accès. */
    public function revokeAll(User $user): void
    {
        $this->entityManager->createQuery('DELETE FROM App\Entity\AssistantAccess a WHERE a.user = :user')
            ->setParameter('user', $user)
            ->execute();
    }

    /** Chaque nuit : jetons expirés, demandes sans suite, accès qui ne peuvent plus être renouvelés. */
    public function purge(): int
    {
        $now = $this->clock->now();
        $deleted = 0;
        foreach ([
            'DELETE FROM App\Entity\AssistantToken t WHERE t.expiresAt <= :date' => $now,
            'DELETE FROM App\Entity\AssistantAccess a WHERE a.codeExpiresAt <= :date AND NOT EXISTS (SELECT t.id FROM App\Entity\AssistantToken t WHERE t.access = a)' => $now,
            'DELETE FROM App\Entity\AssistantClient c WHERE c.createdAt <= :date AND NOT EXISTS (SELECT a.id FROM App\Entity\AssistantAccess a WHERE a.client = c)' => $now->modify(self::UNUSED_CLIENT),
        ] as $query => $date) {
            $deleted += (int) $this->entityManager->createQuery($query)->setParameter('date', $date)->execute();
        }

        return $deleted;
    }

    /**
     * L'assistant dit pour quel serveur il demande l'accès (RFC 8707) : ce doit être celui-ci.
     *
     * @throws OAuthError
     */
    public static function checkResource(string $received, string $resource): void
    {
        if ('' !== $received && rtrim($received, '/') !== $resource) {
            throw new OAuthError('invalid_target', 'L\'accès est demandé pour un autre serveur.');
        }
    }

    private function client(string $identifier): ?AssistantClient
    {
        return $this->entityManager->getRepository(AssistantClient::class)->findOneBy(['identifier' => $identifier]);
    }

    private function token(TokenKind $kind, string $token): ?AssistantToken
    {
        if (!str_starts_with($token, $kind->prefix())) {
            return null;
        }

        return $this->entityManager->getRepository(AssistantToken::class)->findOneBy(['hash' => self::hash($token), 'kind' => $kind]);
    }

    private function issue(AssistantAccess $access): IssuedTokens
    {
        $now = $this->clock->now();
        $tokens = [];
        foreach (TokenKind::cases() as $kind) {
            $tokens[$kind->value] = $kind->prefix().self::secret();
            $this->entityManager->persist(new AssistantToken($access, $kind, self::hash($tokens[$kind->value]), $now->modify($kind->lifetime())));
        }

        return new IssuedTokens($tokens['access'], $tokens['refresh'], $now->modify(TokenKind::Access->lifetime())->getTimestamp() - $now->getTimestamp());
    }

    /**
     * Un refus peut aussi écrire (accès retiré) : il est renvoyé par $work, et levé après l'écriture.
     *
     * @param \Closure(): (IssuedTokens|OAuthError) $work
     *
     * @throws OAuthError
     */
    private function atomically(\Closure $work): IssuedTokens
    {
        $result = $this->entityManager->wrapInTransaction($work);
        if ($result instanceof OAuthError) {
            throw $result;
        }

        return $result;
    }

    private static function invalidGrant(): OAuthError
    {
        return new OAuthError('invalid_grant', 'Code ou jeton refusé : reconnectez l\'assistant à Tickly.');
    }

    private static function secret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** Nom déclaré, sans caractère de contrôle ni caractère invisible qui le ferait passer pour un autre. */
    private static function name(mixed $name): string
    {
        $clean = \is_string($name) && mb_check_encoding($name, 'UTF-8') ? trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $name)) : '';

        return '' === $clean ? 'Assistant sans nom' : mb_substr($clean, 0, 100);
    }
}
