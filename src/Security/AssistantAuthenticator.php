<?php

declare(strict_types=1);

namespace App\Security;

use App\Assistant\AssistantAuthorization;
use App\Entity\AssistantAccess;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Pare-feu du serveur MCP : le jeton d'un assistant, et rien d'autre (ni session, ni cookie).
 * Un refus dit à l'assistant où demander l'accès (RFC 9728).
 */
final class AssistantAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    /** Attribut de la requête où le contrôleur trouve l'accès (App\Entity\AssistantAccess). */
    public const string ACCESS = '_assistant_access';

    public function __construct(
        private readonly AssistantAuthorization $authorization,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has('Authorization');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $access = 1 === preg_match('/^Bearer ([\x21-\x7E]+)$/i', (string) $request->headers->get('Authorization'), $m)
            ? $this->authorization->authenticate($m[1])
            : null;
        if (!$access instanceof AssistantAccess) {
            throw new BadCredentialsException('Jeton inconnu, expiré ou retiré.');
        }
        $request->attributes->set(self::ACCESS, $access);
        $user = $access->getUser();

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->unauthorized('error="invalid_token", ');
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->unauthorized();
    }

    private function unauthorized(string $error = ''): Response
    {
        $metadata = $this->urls->generate('app_assistant_resource_metadata', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);

        return new JsonResponse(['error' => '' === $error ? 'unauthorized' : 'invalid_token'], Response::HTTP_UNAUTHORIZED, [
            'WWW-Authenticate' => \sprintf('Bearer %sresource_metadata="%s", scope="%s"', $error, $metadata, AssistantAuthorization::SCOPE),
        ]);
    }
}
