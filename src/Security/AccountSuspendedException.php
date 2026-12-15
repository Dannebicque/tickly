<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

/**
 * Connexion refusée : le compte est suspendu par un super-admin.
 *
 * Message « personnalisé » pour que le pare-feu ne le remplace pas par « identifiants
 * incorrects » (hide_user_not_found). Levé seulement après le bon mot de passe.
 */
final class AccountSuspendedException extends CustomUserMessageAccountStatusException
{
    public function __construct()
    {
        parent::__construct('Ce compte est suspendu.');
    }
}
