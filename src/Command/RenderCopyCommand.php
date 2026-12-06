<?php

declare(strict_types=1);

namespace App\Command;

use App\Typst\TypstRenderer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(name: 'app:copie:rendre', description: 'Génère un PDF d\'exemple avec Typst : maquette (copie.typ) ou copies d\'une épreuve (epreuve.typ et exemple.json)')]
final readonly class RenderCopyCommand
{
    public function __construct(private TypstRenderer $renderer)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Fichier PDF à écrire')] string $output = 'var/copie-exemple.pdf',
        #[Option('Numéro de copie imprimé sur chaque page (maquette)')] string $copie = '0007',
        #[Option('Gabarit de templates/typst/ : copie.typ ou epreuve.typ')] string $gabarit = 'copie.typ',
    ): int {
        if (!$this->renderer->isAvailable()) {
            $io->error('Typst est introuvable. Lancez la commande dans le conteneur php (docker compose exec php …) ou réglez TYPST_BIN.');

            return Command::FAILURE;
        }

        (new Filesystem())->dumpFile($output, $this->renderer->render($gabarit, ['copie' => $copie]));
        $io->success(\sprintf('%s écrit dans %s (%s).', $gabarit, $output, $this->renderer->version()));

        return Command::SUCCESS;
    }
}
