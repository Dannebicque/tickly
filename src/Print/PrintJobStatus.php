<?php

declare(strict_types=1);

namespace App\Print;

/** Où en est une préparation de PDF. Une préparation réussie n'est plus gardée : le PDF est là. */
enum PrintJobStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Failed = 'failed';
}
