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

#[AsCommand(name: 'app:copie:rendre', description: 'Génère le PDF de la copie d\'exemple avec Typst')]
final readonly class RenderCopyCommand
{
    public function __construct(private TypstRenderer $renderer)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Fichier PDF à écrire')] string $output = 'var/copie-exemple.pdf',
        #[Option('Numéro de copie imprimé sur chaque page')] string $copie = '0007',
    ): int {
        if (!$this->renderer->isAvailable()) {
            $io->error('Typst est introuvable. Lancez la commande dans le conteneur php (docker compose exec php …) ou réglez TYPST_BIN.');

            return Command::FAILURE;
        }

        (new Filesystem())->dumpFile($output, $this->renderer->render('copie.typ', ['copie' => $copie]));
        $io->success(\sprintf('Copie %s écrite dans %s (%s).', $copie, $output, $this->renderer->version()));

        return Command::SUCCESS;
    }
}
