<?php

declare(strict_types=1);

namespace App\Identification;

/**
 * Comment une copie a été rapprochée d'un élève.
 */
enum IdentityMode: string
{
    /** Numéro lu (ou tranché à la vérification) et celui d'un seul élève. */
    case Auto = 'auto';
    /** Élève choisi par l'enseignant. */
    case Manual = 'manual';
    /** Copie écartée par l'enseignant : elle ne compte pour aucun élève. */
    case Ignored = 'ignored';
    /** Le même élève est désigné par plusieurs copies. */
    case Conflict = 'conflict';
    /** Numéro lu, mais d'aucun élève de la liste. */
    case Unknown = 'unknown';
    /** Pas de numéro lisible sur la copie. */
    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Numéro lu',
            self::Manual => 'À la main',
            self::Ignored => 'Écartée',
            self::Conflict => 'Conflit',
            self::Unknown => 'Numéro inconnu',
            self::Missing => 'Numéro illisible',
        };
    }

    /** Type de pastille (composant Badge). */
    public function badge(): string
    {
        return match ($this) {
            self::Auto => 'ok',
            self::Manual => 'accent',
            self::Ignored => 'neutral',
            default => 'warn',
        };
    }

    public function needsAction(): bool
    {
        return \in_array($this, [self::Conflict, self::Unknown, self::Missing], true);
    }
}
