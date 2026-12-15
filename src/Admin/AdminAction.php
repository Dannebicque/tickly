<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Action d'administration inscrite au journal d'audit.
 */
enum AdminAction: string
{
    case Promote = 'promotion';
    case Demote = 'retrait-admin';
    case Suspend = 'suspension';
    case Reinstate = 'reactivation';

    public function label(): string
    {
        return match ($this) {
            self::Promote => 'Rôle super-admin donné',
            self::Demote => 'Rôle super-admin retiré',
            self::Suspend => 'Compte suspendu',
            self::Reinstate => 'Compte réactivé',
        };
    }
}
