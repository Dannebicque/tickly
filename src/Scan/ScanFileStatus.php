<?php

declare(strict_types=1);

namespace App\Scan;

/** Où en est la lecture d'un fichier déposé. */
enum ScanFileStatus: string
{
    case Queued = 'queued';
    case Reading = 'reading';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'En attente',
            self::Reading => 'Lecture en cours',
            self::Done => 'Lu',
            self::Failed => 'Illisible',
        };
    }

    /** Type du badge (composant Badge). */
    public function badge(): string
    {
        return match ($this) {
            self::Queued, self::Reading => 'accent',
            self::Done => 'ok',
            self::Failed => 'warn',
        };
    }

    public function isPending(): bool
    {
        return self::Queued === $this || self::Reading === $this;
    }
}
