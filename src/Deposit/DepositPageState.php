<?php

declare(strict_types=1);

namespace App\Deposit;

/** Ce que devient une page d'un dépôt depuis l'accueil. */
enum DepositPageState: string
{
    /** Rattachée à son épreuve, par son QR code ou à la main. */
    case Attached = 'attached';
    /** Ni QR code ni repère : énoncé, page blanche ou verso. */
    case Blank = 'blank';
    /** À rattacher à la main : QR code illisible ou d'une épreuve inconnue. */
    case Pending = 'pending';
    /** Écartée par l'enseignant. */
    case Dismissed = 'dismissed';
}
