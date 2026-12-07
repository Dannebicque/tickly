<?php

declare(strict_types=1);

namespace App\Print;

/**
 * Message Messenger : préparer un PDF d'impression d'une épreuve (traité par le worker).
 * La demande elle-même, et son état, est une ligne PrintJob.
 */
final readonly class GeneratePrintDocument
{
    public function __construct(
        public int $printJobId,
    ) {
    }
}
