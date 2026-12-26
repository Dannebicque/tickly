<?php

declare(strict_types=1);

namespace App\Assistant;

/** Les deux jetons OAuth d'un assistant. */
enum TokenKind: string
{
    /** Présenté à chaque appel (« access token »). */
    case Access = 'access';
    /** Échangé contre une nouvelle paire quand le premier expire (« refresh token »). */
    case Refresh = 'refresh';

    public function prefix(): string
    {
        return self::Access === $this ? 'tickly_a_' : 'tickly_r_';
    }

    public function lifetime(): string
    {
        return self::Access === $this ? '+1 hour' : '+90 days';
    }
}
