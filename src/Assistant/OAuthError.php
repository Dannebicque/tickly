<?php

declare(strict_types=1);

namespace App\Assistant;

/** Demande refusée, avec un code d'erreur OAuth 2.1 que l'assistant sait lire. */
final class OAuthError extends \RuntimeException
{
    public function __construct(public readonly string $error, string $description)
    {
        parent::__construct($description);
    }
}
