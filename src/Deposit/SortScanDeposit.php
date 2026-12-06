<?php

declare(strict_types=1);

namespace App\Deposit;

/**
 * Message Messenger : trier un fichier déposé depuis l'accueil (traité par le worker).
 */
final readonly class SortScanDeposit
{
    public function __construct(
        public int $depositId,
    ) {
    }
}
