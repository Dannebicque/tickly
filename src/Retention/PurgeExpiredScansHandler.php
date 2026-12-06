<?php

declare(strict_types=1);

namespace App\Retention;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PurgeExpiredScansHandler
{
    public function __construct(
        private ScanPurger $purger,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(PurgeExpiredScans $message): void
    {
        $report = $this->purger->run();
        $this->logger->info('Conservation des scans : {files} fichier(s) et {deposits} dépôt(s) effacés, {warned} enseignant(s) prévenu(s), {failed} e-mail(s) en échec.', [
            'files' => $report->filesErased,
            'deposits' => $report->depositsErased,
            'warned' => $report->teachersWarned,
            'failed' => $report->warningsFailed,
        ]);
    }
}
