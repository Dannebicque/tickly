<?php

declare(strict_types=1);

namespace App\Retention;

use App\Account\Plan\RemindExpiringAccess;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Chaque nuit à 3 h : conservation des scans, puis rappels d'échéance des accès complets offerts.
 * Consommé par le worker (messenger:consume async scheduler_retention) ; la conservation se lance
 * aussi à la main avec app:scans:conservation.
 */
#[AsSchedule('retention')]
final class RetentionSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())->add(
            RecurringMessage::every('1 day', new PurgeExpiredScans(), from: new \DateTimeImmutable('03:00')),
            RecurringMessage::every('1 day', new RemindExpiringAccess(), from: new \DateTimeImmutable('03:10')),
        );
    }
}
