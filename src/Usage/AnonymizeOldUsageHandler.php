<?php

declare(strict_types=1);

namespace App\Usage;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class AnonymizeOldUsageHandler
{
    public function __construct(private UsageRetention $retention, private LoggerInterface $logger)
    {
    }

    public function __invoke(AnonymizeOldUsage $message): void
    {
        $this->logger->info('Journal d\'usage : {count} ligne(s) de plus de {months} mois rendues anonymes.', [
            'count' => $this->retention->anonymize(),
            'months' => UsageRetention::MONTHS,
        ]);
    }
}
