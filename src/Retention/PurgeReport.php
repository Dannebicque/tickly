<?php

declare(strict_types=1);

namespace App\Retention;

/** Bilan d'un passage de ScanPurger. */
final class PurgeReport
{
    public int $filesErased = 0;
    public int $depositsErased = 0;
    public int $teachersWarned = 0;
    public int $warningsFailed = 0;
}
