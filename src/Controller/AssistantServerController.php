<?php

declare(strict_types=1);

namespace App\Controller;

use App\Assistant\AssistantAuthorization;
use App\Assistant\IssuedTokens;
use App\Assistant\McpEndpoint;
use App\Assistant\OAuthError;
use App\Entity\AssistantAccess;
use App\Security\AssistantAuthenticator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Ce que les assistants IA appellent d'eux-mêmes : le serveur MCP, sa description et la remise des jetons.
 * L'écran où l'enseignant accepte est dans AssistantController.
 */
final readonly class AssistantServerController
{
    public function __construct(
        private AssistantAuthorization $authorization,
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'limiter.assistant_registration')]
        private RateLimiterFactoryInterface $registrationLimiter,
        #[Autowire(service: 'limiter.assistant_calls')]
        private RateLimiterFactoryInterface $callLimiter,
    ) {
    }

    #[Route('/mcp', name: 'app_mcp', methods: ['GET', 'POST', 'DELETE'])]
    public function mcp(Request $request, McpEndpoint $endpoint): Response
    {
        $access = $request->attributes->get(AssistantAuthenticator::ACCESS);
        \assert($access instanceof AssistantAccess);

        $limit = $this->callLimiter->create((string) $access->getId())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Trop de demandes. Réessayez dans un instant.'], Response::HTTP_TOO_MANY_REQUESTS, [
                'Retry-After' => max(1, $limit->getRetryAfter()->getTimestamp() - time()),
            ]);
        }

        return $endpoint->handle($request, $access);
    }

    /** Où demander l'accès au serveur MCP (RFC 9728). */
    #[Route('/.well-known/oauth-protected-resource/mcp', name: 'app_assistant_resource_metadata', methods: ['GET'])]
    #[Route('/.well-known/oauth-protected-resource', name: 'app_assistant_resource_metadata_root', methods: ['GET'])]
    public function resourceMetadata(): JsonResponse
    {
        return new JsonResponse([
            'resource' => $this->url('app_mcp'),
            'authorization_servers' => [$this->issuer()],
            'scopes_supported' => [AssistantAuthorization::SCOPE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Tickly',
        ]);
    }

    /** Comment demander l'accès (RFC 8414). */
    #[Route('/.well-known/oauth-authorization-server', name: 'app_assistant_server_metadata', methods: ['GET'])]
    public function serverMetadata(): JsonResponse
    {
        return new JsonResponse([
            'issuer' => $this->issuer(),
            'authorization_endpoint' => $this->url('app_assistant_authorize'),
            'token_endpoint' => $this->url('app_assistant_token'),
            'registration_endpoint' => $this->url('app_assistant_register'),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
            'scopes_supported' => [AssistantAuthorization::SCOPE, 'offline_access'],
        ]);
    }

    /** Un assistant se présente (RFC 7591). Aucun accès n'est donné ici : l'enseignant décide ensuite. */
    #[Route('/oauth/enregistrer', name: 'app_assistant_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        if (!$this->registrationLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            return self::error(new OAuthError('temporarily_unavailable', 'Trop de demandes. Réessayez plus tard.'), Response::HTTP_TOO_MANY_REQUESTS);
        }
        $metadata = json_decode($request->getContent(), true, 16);
        try {
            $client = $this->authorization->register(\is_array($metadata) ? $metadata : []);
        } catch (OAuthError $e) {
            return self::error($e);
        }

        return self::noStore(new JsonResponse([
            'client_id' => $client->getIdentifier(),
            'client_id_issued_at' => $client->getCreatedAt()->getTimestamp(),
            'client_name' => $client->getName(),
            'redirect_uris' => $client->getRedirectUris(),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'scope' => AssistantAuthorization::SCOPE,
        ], Response::HTTP_CREATED));
    }

    /** Échange un code, ou un jeton de renouvellement, contre une paire de jetons. */
    #[Route('/oauth/jeton', name: 'app_assistant_token', methods: ['POST'])]
    public function token(Request $request): JsonResponse
    {
        $post = static function (string $key) use ($request): string {
            $value = $request->request->all()[$key] ?? '';

            return \is_string($value) ? $value : '';
        };
        try {
            AssistantAuthorization::checkResource($post('resource'), $this->url('app_mcp'));
            $tokens = match ($post('grant_type')) {
                'authorization_code' => $this->authorization->exchangeCode($post('client_id'), $post('code'), $post('redirect_uri'), $post('code_verifier')),
                'refresh_token' => $this->authorization->renew($post('client_id'), $post('refresh_token')),
                default => throw new OAuthError('unsupported_grant_type', 'grant_type : authorization_code ou refresh_token.'),
            };
        } catch (OAuthError $e) {
            return self::error($e);
        }

        return self::noStore(new JsonResponse(self::tokenResponse($tokens)));
    }

    /** @return array<string, string|int> */
    private static function tokenResponse(IssuedTokens $tokens): array
    {
        return [
            'access_token' => $tokens->accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $tokens->expiresIn,
            'refresh_token' => $tokens->refreshToken,
            'scope' => AssistantAuthorization::SCOPE,
        ];
    }

    private static function error(OAuthError $error, int $status = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        return self::noStore(new JsonResponse(['error' => $error->error, 'error_description' => $error->getMessage()], $status));
    }

    private static function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function url(string $route): string
    {
        return $this->urls->generate($route, referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** Adresse de l'instance, sans barre finale : la même partout, les assistants la comparent à l'identique. */
    private function issuer(): string
    {
        return rtrim($this->url('app_home'), '/');
    }
}
