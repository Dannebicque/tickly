<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\AccessGrant;
use App\Entity\User;
use App\Usage\UsageKind;
use Doctrine\DBAL\Connection;

/**
 * Chiffres du tableau de bord : des totaux, par mois ou par compte. Rien d'autre.
 *
 * Lit seulement les comptes, les accès offerts et le journal d'usage (UsageEvent),
 * jamais les épreuves ni les élèves (voir AdminIsolationTest).
 */
final readonly class UsageStats
{
    public const int MONTHS = 12;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return array{users: int, newUsers: int, activeUsers: int, suspended: int, grants: int, grantsEnding: int}
     */
    public function totals(\DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        $since = $now->modify(\sprintf('-%d days', UserFilter::ACTIVE_DAYS))->format('Y-m-d H:i:s');
        $today = AccessGrant::today($now);
        $users = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS users,
                    COUNT(*) FILTER (WHERE created_at >= :since) AS new_users,
                    COUNT(*) FILTER (WHERE last_login_at >= :since) AS active_users,
                    COUNT(*) FILTER (WHERE suspended_at IS NOT NULL) AS suspended
             FROM app_user',
            ['since' => $since],
        ) ?: [];
        $grants = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS grants,
                    COUNT(*) FILTER (WHERE expires_on IS NOT NULL AND expires_on <= :limit) AS ending
             FROM access_grant WHERE revoked_at IS NULL AND (expires_on IS NULL OR expires_on >= :today)',
            ['today' => $today->format('Y-m-d'), 'limit' => $today->modify('+30 days')->format('Y-m-d')],
        ) ?: [];

        return [
            'users' => (int) ($users['users'] ?? 0),
            'newUsers' => (int) ($users['new_users'] ?? 0),
            'activeUsers' => (int) ($users['active_users'] ?? 0),
            'suspended' => (int) ($users['suspended'] ?? 0),
            'grants' => (int) ($grants['grants'] ?? 0),
            'grantsEnding' => (int) ($grants['ending'] ?? 0),
        ];
    }

    /**
     * Les 12 derniers mois, du plus ancien au mois en cours.
     *
     * @return list<array{month: \DateTimeImmutable, newUsers: int, activeUsers: int, usage: array<string, int>}>
     */
    public function monthly(\DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        // Les dates sont enregistrées à l'heure du serveur (date.timezone) : les mois se comptent pareil
        $current = $now->modify('first day of this month')->setTime(0, 0);
        $first = $current->modify(\sprintf('-%d months', self::MONTHS - 1));

        $months = [];
        for ($m = $first; $m <= $current; $m = $m->modify('+1 month')) {
            $months[$m->format('Y-m')] = ['month' => $m, 'newUsers' => 0, 'activeUsers' => 0, 'usage' => array_fill_keys(array_map(static fn (UsageKind $k): string => $k->value, UsageKind::cases()), 0)];
        }
        $from = $first->format('Y-m-d H:i:s');
        $month = "to_char(%s, 'YYYY-MM')";

        foreach ($this->connection->fetchAllAssociative('SELECT '.\sprintf($month, 'created_at').' AS m, COUNT(*) AS n FROM app_user WHERE created_at >= :from GROUP BY m', ['from' => $from]) as $row) {
            if (isset($months[$row['m']])) {
                $months[$row['m']]['newUsers'] = (int) $row['n'];
            }
        }
        // Comptes actifs : au moins un usage noté dans le mois
        foreach ($this->connection->fetchAllAssociative('SELECT '.\sprintf($month, 'occurred_at').' AS m, COUNT(DISTINCT user_id) AS n FROM usage_event WHERE occurred_at >= :from GROUP BY m', ['from' => $from]) as $row) {
            if (isset($months[$row['m']])) {
                $months[$row['m']]['activeUsers'] = (int) $row['n'];
            }
        }
        foreach ($this->connection->fetchAllAssociative('SELECT '.\sprintf($month, 'occurred_at').' AS m, kind, SUM(quantity) AS n FROM usage_event WHERE occurred_at >= :from GROUP BY m, kind', ['from' => $from]) as $row) {
            if (isset($months[$row['m']]['usage'][$row['kind']])) {
                $months[$row['m']]['usage'][$row['kind']] = (int) $row['n'];
            }
        }

        return array_values($months);
    }

    /**
     * Usages d'un compte sur les 12 derniers mois. Lu en base à chaque appel.
     *
     * @phpstan-impure
     *
     * @return array<string, int> par UsageKind
     */
    public function forUser(User $user, \DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        $totals = array_fill_keys(array_map(static fn (UsageKind $k): string => $k->value, UsageKind::cases()), 0);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT kind, SUM(quantity) AS n FROM usage_event WHERE user_id = :user AND occurred_at >= :from GROUP BY kind',
            ['user' => $user->getId(), 'from' => $now->modify(\sprintf('-%d months', self::MONTHS))->format('Y-m-d H:i:s')],
        );
        foreach ($rows as $row) {
            if (isset($totals[$row['kind']])) {
                $totals[$row['kind']] = (int) $row['n'];
            }
        }

        return $totals;
    }
}
