<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\DemoLoader;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Remplit un compte avec les épreuves d'exemple (développement, audit d'accessibilité). */
#[AsCommand(name: 'app:demo:charger', description: 'Ajoute les épreuves d\'exemple à un compte')]
final readonly class LoadDemoCommand
{
    public function __construct(
        private UserRepository $users,
        private DemoLoader $loader,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Adresse e-mail du compte')] string $email): int
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            $io->error(\sprintf('Aucun compte %s : créez-le d\'abord avec app:compte:creer.', $email));

            return Command::FAILURE;
        }

        $added = $this->loader->load($user);
        $io->success(\sprintf('%d épreuve(s) d\'exemple ajoutée(s) au compte %s.', $added, $user->getEmail()));

        return Command::SUCCESS;
    }
}
