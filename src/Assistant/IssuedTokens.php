<?php

declare(strict_types=1);

namespace App\Assistant;

/** Paire de jetons à remettre à l'assistant : le seul moment où ils sont connus en clair. */
final readonly class IssuedTokens
{
    public function __construct(
        #[\SensitiveParameter]
        public string $accessToken,
        #[\SensitiveParameter]
        public string $refreshToken,
        public int $expiresIn,
    ) {
    }
}
