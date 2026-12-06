<?php

declare(strict_types=1);

namespace App\Retention;

use App\Entity\ScanDeposit;
use App\Entity\ScanFile;

/**
 * Durée de conservation des scans, décidée avec les enseignants : 6 mois après le dépôt.
 *
 * Les scans montrent l'écriture et le numéro des élèves : passé ce délai, les fichiers et les
 * images des pages sont effacés. Les résultats de lecture (cases, décisions, notes) restent.
 * Un avertissement part par e-mail et s'affiche à l'écran WARNING_DAYS jours avant ; rien n'est
 * effacé tant que l'avertissement n'est pas parti depuis WARNING_DAYS jours.
 */
final class ScanRetention
{
    public const int MONTHS = 6;
    public const int WARNING_DAYS = 14;

    /** Date d'effacement prévue d'un fichier déposé à $uploadedAt (sans compter un avertissement tardif). */
    public static function erasesAt(\DateTimeImmutable $uploadedAt, ?\DateTimeImmutable $warnedAt = null): \DateTimeImmutable
    {
        $planned = $uploadedAt->modify(\sprintf('+%d months', self::MONTHS));
        $notice = $warnedAt?->modify(\sprintf('+%d days', self::WARNING_DAYS));

        return null !== $notice && $notice > $planned ? $notice : $planned;
    }

    /** Fichiers déposés avant cette date : à annoncer. */
    public static function warnBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        // Dans cet ordre : la date d'effacement (dépôt + 6 mois) moins 14 jours
        return $now->modify(\sprintf('+%d days', self::WARNING_DAYS))->modify(\sprintf('-%d months', self::MONTHS));
    }

    /** Fichiers déposés avant cette date… */
    public static function eraseBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d months', self::MONTHS));
    }

    /** … et annoncés avant celle-ci : à effacer. */
    public static function warnedBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d days', self::WARNING_DAYS));
    }

    /** L'effacement est proche (avertissement affiché à l'écran). */
    public static function isSoon(\DateTimeImmutable $uploadedAt, \DateTimeImmutable $now): bool
    {
        return $uploadedAt <= self::warnBefore($now);
    }

    /**
     * Prochain effacement à annoncer à l'écran : null si aucun fichier n'est concerné dans les WARNING_DAYS jours.
     *
     * @param iterable<ScanFile|ScanDeposit> $files
     */
    public static function nextErasure(iterable $files, \DateTimeImmutable $now = new \DateTimeImmutable()): ?\DateTimeImmutable
    {
        $next = null;
        foreach ($files as $file) {
            if (($file instanceof ScanFile && $file->isErased()) || !self::isSoon($file->getUploadedAt(), $now)) {
                continue;
            }
            $at = self::erasesAt($file->getUploadedAt(), $file->getRetentionWarnedAt() ?? $now);
            $next = null === $next || $at < $next ? $at : $next;
        }

        return $next;
    }
}
