<?php

declare(strict_types=1);

namespace App\Retention;

use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Chaque nuit à 3 h : conservation des scans. Consommé par le worker
 * (messenger:consume async scheduler_retention), ou lancé à la main avec app:scans:conservation.
 */
#[AsSchedule('retention')]
final class RetentionSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())->add(
            RecurringMessage::every('1 day', new PurgeExpiredScans(), from: new \DateTimeImmutable('03:00')),
        );
    }
}
