<?php

declare(strict_types=1);

namespace App\Command;

use App\Retention\ScanPurger;
use App\Retention\ScanRetention;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Ce que fait le planificateur chaque nuit (RetentionSchedule), à la demande. */
#[AsCommand(name: 'app:scans:conservation', description: 'Prévient puis efface les scans déposés il y a plus de 6 mois')]
final readonly class PurgeScansCommand
{
    public function __construct(
        private ScanPurger $purger,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Montre ce qui serait fait, sans rien effacer ni envoyer')] bool $simulation = false): int
    {
        $report = $this->purger->run(simulate: $simulation);
        $io->listing([
            \sprintf('%d fichier(s) de scans effacé(s), résultats de lecture conservés', $report->filesErased),
            \sprintf('%d dépôt(s) de l\'accueil effacé(s)', $report->depositsErased),
            \sprintf('%d enseignant(s) prévenu(s) par e-mail (%d jours avant l\'effacement)', $report->teachersWarned, ScanRetention::WARNING_DAYS),
        ]);
        if ($report->warningsFailed > 0) {
            $io->warning(\sprintf('%d e-mail(s) non envoyé(s) : vérifiez MAILER_DSN. Ces scans ne seront pas effacés tant que l\'avertissement n\'est pas parti.', $report->warningsFailed));

            return Command::FAILURE;
        }
        $io->success($simulation ? 'Simulation terminée : rien n\'a été modifié.' : 'Conservation des scans appliquée.');

        return Command::SUCCESS;
    }
}
