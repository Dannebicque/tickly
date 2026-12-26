<?php

declare(strict_types=1);

namespace App\Storage;

use App\Entity\User;
use App\Exam\ExamImages;
use App\Print\CopyGenerator;
use App\Repository\ExamRepository;
use App\Scan\ScanStorage;
use App\Twig\FormatExtension;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Plafond de stockage par compte : scans, copies générées et images des sujets.
 *
 * La place est mesurée sur le disque à chaque demande : elle est toujours juste, même après un effacement
 * automatique. Le plafond s'applique à ce que l'enseignant envoie ou demande ; les fichiers produits ensuite
 * par la lecture (pages triées, pages à vérifier) peuvent le dépasser un peu, sans faire échouer la lecture.
 * Réglage : TICKLY_STORAGE_PER_ACCOUNT_MB, 0 = pas de plafond.
 */
final readonly class AccountStorage
{
    public function __construct(
        private ExamRepository $exams,
        private ScanStorage $scans,
        private CopyGenerator $copies,
        private ExamImages $images,
        private FormatExtension $format,
        #[Autowire('%env(int:TICKLY_STORAGE_PER_ACCOUNT_MB)%')]
        private int $megabytes,
    ) {
    }

    public function usage(User $user): StorageUsage
    {
        $bytes = $this->scans->ownerDepositBytes($user);
        foreach ($this->exams->findBy(['owner' => $user]) as $exam) {
            $bytes += $this->scans->examBytes($exam) + $this->copies->bytes($exam) + $this->images->bytes($exam);
        }

        return new StorageUsage($bytes, $this->megabytes > 0 ? $this->megabytes * 1024 * 1024 : null);
    }

    /** Explication à afficher si le compte n'a plus la place pour ces octets, sinon null. */
    public function refuse(User $user, int $incoming = 0): ?string
    {
        if ($this->megabytes <= 0) {
            return null;
        }
        $usage = $this->usage($user);
        if ($usage->accepts($incoming)) {
            return null;
        }
        $limit = $this->format->frBytes((int) $usage->limit);

        return ($usage->isFull()
            ? \sprintf('Votre espace est plein (%s).', $limit)
            : \sprintf('Pas assez de place : il vous reste %s sur %s, et il en faut %s.', $this->format->frBytes((int) $usage->limit - $usage->used), $limit, $this->format->frBytes($incoming))
        ).' Supprimez d\'anciens scans ou des épreuves terminées, puis réessayez.';
    }
}
