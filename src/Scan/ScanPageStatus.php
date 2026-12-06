<?php

declare(strict_types=1);

namespace App\Scan;

/** Résultat de la lecture d'une page (même valeurs que scanner/tickly_scanner/read.py). */
enum ScanPageStatus: string
{
    /** Page rattachée à sa copie, cases lues (certaines peuvent rester à vérifier). */
    case Ok = 'ok';
    /** Ni QR code ni repère : page blanche ou verso. */
    case Blank = 'blank';
    /** QR code illisible : la page ne peut pas être rattachée à une copie. */
    case Unidentified = 'unidentified';
    /** QR code d'une autre épreuve. */
    case Foreign = 'foreign';
    /** Copie identifiée mais moins de trois repères visibles : cases impossibles à situer. */
    case Unaligned = 'unaligned';
}
