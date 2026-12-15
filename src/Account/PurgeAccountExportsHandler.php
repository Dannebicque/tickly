<?php

declare(strict_types=1);

namespace App\Account;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PurgeAccountExportsHandler
{
    public function __construct(private AccountExportDelivery $delivery, private LoggerInterface $logger)
    {
    }

    public function __invoke(PurgeAccountExports $message): void
    {
        $this->logger->info('Données des comptes : {count} archive(s) de plus de {days} jours effacée(s).', [
            'count' => $this->delivery->purge(),
            'days' => AccountExportDelivery::LIFETIME_DAYS,
        ]);
    }
}
