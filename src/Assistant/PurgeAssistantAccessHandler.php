<?php

declare(strict_types=1);

namespace App\Assistant;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PurgeAssistantAccessHandler
{
    public function __construct(private AssistantAuthorization $authorization, private LoggerInterface $logger)
    {
    }

    public function __invoke(PurgeAssistantAccess $message): void
    {
        $this->logger->info('Assistants IA : {count} jeton(s), accès ou demande(s) expirés effacés.', ['count' => $this->authorization->purge()]);
    }
}
