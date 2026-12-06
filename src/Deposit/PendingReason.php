<?php

declare(strict_types=1);

namespace App\Deposit;

/** Pourquoi une page attend d'être rattachée à la main. */
enum PendingReason: string
{
    /** Repères d'angle visibles, mais QR code illisible (tache, pli, déchirure). */
    case Unreadable = 'unreadable';
    /** QR code lu, mais d'aucune épreuve de ce compte (épreuve supprimée, autre compte, autre logiciel). */
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Unreadable => 'QR code illisible',
            self::Unknown => 'QR code d\'une épreuve introuvable dans votre compte',
        };
    }
}
