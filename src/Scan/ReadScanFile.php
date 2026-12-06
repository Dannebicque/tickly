<?php

declare(strict_types=1);

namespace App\Scan;

/**
 * Message Messenger : lire un fichier de scans déposé (traité par le worker).
 */
final readonly class ReadScanFile
{
    public function __construct(
        public int $scanFileId,
    ) {
    }
}
