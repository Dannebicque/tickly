<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Entity\AssistantClient;

/** Demande d'accès vérifiée : elle peut être montrée à l'enseignant. */
final readonly class AuthorizationRequest
{
    public function __construct(
        public AssistantClient $client,
        public string $redirectUri,
        public string $codeChallenge,
        public ?string $state,
    ) {
    }

    /** Site où l'enseignant sera renvoyé : seul indice fiable de qui demande l'accès. */
    public function host(): string
    {
        return (string) parse_url($this->redirectUri, \PHP_URL_HOST);
    }

    /** L'assistant est un programme installé sur l'ordinateur de l'enseignant (Claude Code, par exemple). */
    public function isLocal(): bool
    {
        return RedirectUri::isLoopback($this->redirectUri);
    }

    /**
     * Adresse de retour, avec le code ou le refus.
     *
     * @param array<string, string> $parameters
     */
    public function returnUrl(array $parameters): string
    {
        if (null !== $this->state) {
            $parameters['state'] = $this->state;
        }

        return $this->redirectUri.(str_contains($this->redirectUri, '?') ? '&' : '?').http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986);
    }
}
