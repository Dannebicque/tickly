<?php

declare(strict_types=1);

namespace App\Admin;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Santé du service : file des tâches de fond, tâches en échec, place occupée.
 *
 * Des états et des nombres : jamais le contenu d'une épreuve. Les tables des scans et des
 * PDF ne sont lues que pour compter leurs états (voir AdminIsolationTest).
 */
final readonly class ServiceHealth
{
    /** Une tâche en attente depuis plus longtemps : le worker semble arrêté. */
    public const int STALE_MINUTES = 10;

    private const int ERROR_MAX_LENGTH = 300;

    /** Types de tâche en mots, par nom court de la classe du message. */
    private const array LABELS = [
        'ReadScanFile' => 'Lecture d\'un fichier de scans',
        'SortScanDeposit' => 'Tri d\'un dépôt de scans',
        'GeneratePrintDocument' => 'Copies ou corrigé d\'une épreuve',
        'PurgeExpiredScans' => 'Conservation des scans (nuit)',
        'RemindExpiringAccess' => 'Rappels d\'accès offerts (nuit)',
        'AnonymizeOldUsage' => 'Journal d\'usage (nuit)',
        'PurgeAccountExports' => 'Archives de données des comptes (nuit)',
        'SendEmailMessage' => 'Envoi d\'un e-mail',
    ];

    public function __construct(
        private Connection $connection,
        #[Autowire(service: 'messenger.transport.failed')]
        private ListableReceiverInterface $failed,
        private MessageBusInterface $bus,
        private CacheInterface $cache,
        #[Autowire('%app.scans_dir%')]
        private string $scansDir,
        #[Autowire('%app.copies_dir%')]
        private string $copiesDir,
        #[Autowire('%app.images_dir%')]
        private string $imagesDir,
        #[Autowire('%kernel.project_dir%/var')]
        private string $varDir,
    ) {
    }

    /**
     * Nombre de fichiers de scans, de dépôts et de PDF par état, plus la plus vieille tâche en attente.
     *
     * @return array{scanFiles: array<string, int>, deposits: array<string, int>, printJobs: array<string, int>, waiting: int, oldestWaiting: ?\DateTimeImmutable, stale: bool}
     */
    public function queue(\DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        $count = fn (string $sql): array => array_map(intval(...), $this->connection->fetchAllKeyValue($sql));
        $oldest = $this->connection->fetchOne("SELECT MIN(available_at) FROM messenger_messages WHERE queue_name = 'default' AND delivered_at IS NULL AND available_at <= :now", ['now' => $now->format('Y-m-d H:i:s')]);
        $waiting = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default' AND delivered_at IS NULL");
        $oldestAt = \is_string($oldest) ? new \DateTimeImmutable($oldest) : null;

        return [
            'scanFiles' => $count('SELECT status, COUNT(*) FROM scan_file WHERE erased_at IS NULL GROUP BY status'),
            'deposits' => $count('SELECT status, COUNT(*) FROM scan_deposit GROUP BY status'),
            'printJobs' => $count('SELECT status, COUNT(*) FROM print_job GROUP BY status'),
            'waiting' => $waiting,
            'oldestWaiting' => $oldestAt,
            'stale' => null !== $oldestAt && $oldestAt < $now->modify(\sprintf('-%d minutes', self::STALE_MINUTES)),
        ];
    }

    /** @return list<FailedTask> les plus récentes d'abord */
    public function failedTasks(int $limit = 50): array
    {
        $tasks = [];
        foreach ($this->failed->all($limit) as $envelope) {
            $tasks[] = $this->describe($envelope);
        }
        usort($tasks, static fn (FailedTask $a, FailedTask $b): int => ($b->failedAt?->getTimestamp() ?? 0) <=> ($a->failedAt?->getTimestamp() ?? 0));

        return $tasks;
    }

    /** Remet la tâche dans la file normale. Null si elle n'existe plus. */
    public function retry(string $id): ?FailedTask
    {
        $envelope = $this->failed->find($id);
        if (null === $envelope) {
            return null;
        }
        $task = $this->describe($envelope);
        $this->bus->dispatch($envelope->getMessage());
        $this->failed->reject($envelope);

        return $task;
    }

    /** Retire la tâche sans la relancer. Null si elle n'existe plus. */
    public function discard(string $id): ?FailedTask
    {
        $envelope = $this->failed->find($id);
        if (null === $envelope) {
            return null;
        }
        $this->failed->reject($envelope);

        return $this->describe($envelope);
    }

    /**
     * Place occupée, en octets. Calcul gardé 10 minutes : parcourir les scans prend du temps.
     *
     * @return array{scans: int, copies: int, images: int, database: int, free: ?int, total: ?int, measuredAt: \DateTimeImmutable}
     */
    public function storage(bool $refresh = false): array
    {
        if ($refresh) {
            $this->cache->delete('admin_storage');
        }

        /* @var array{scans: int, copies: int, images: int, database: int, free: ?int, total: ?int, measuredAt: \DateTimeImmutable} */
        return $this->cache->get('admin_storage', function (ItemInterface $item): array {
            $item->expiresAfter(600);
            $free = @disk_free_space($this->varDir);
            $total = @disk_total_space($this->varDir);

            return [
                'scans' => self::size($this->scansDir),
                'copies' => self::size($this->copiesDir),
                'images' => self::size($this->imagesDir),
                'database' => (int) $this->connection->fetchOne('SELECT pg_database_size(current_database())'),
                'free' => false === $free ? null : (int) $free,
                'total' => false === $total ? null : (int) $total,
                'measuredAt' => new \DateTimeImmutable(),
            ];
        });
    }

    private function describe(Envelope $envelope): FailedTask
    {
        $class = $envelope->getMessage()::class;
        $short = substr($class, (int) strrpos($class, '\\') + 1);
        $error = $envelope->last(ErrorDetailsStamp::class)?->getExceptionMessage() ?? '';
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();

        return new FailedTask(
            (string) $id,
            self::LABELS[$short] ?? 'Autre tâche ('.$short.')',
            $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt(),
            mb_strlen($error) > self::ERROR_MAX_LENGTH ? mb_substr($error, 0, self::ERROR_MAX_LENGTH).'…' : $error,
        );
    }

    private static function size(string $directory): int
    {
        if (!is_dir($directory)) {
            return 0;
        }
        $bytes = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $bytes += $file->getSize();
            }
        }

        return $bytes;
    }
}
