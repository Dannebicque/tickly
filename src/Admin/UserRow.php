<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\User;

/**
 * Une ligne de la liste des inscrits : le compte et des nombres, jamais de contenu.
 */
final readonly class UserRow
{
    public function __construct(
        public User $user,
        public int $exams,
    ) {
    }
}
