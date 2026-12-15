<?php

declare(strict_types=1);

namespace App\Command;

use App\Admin\AdminAction;
use App\Admin\AdminAudit;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Donne le rôle super-admin à un compte existant. Aucun écran ne le permet :
 * il faut un accès au serveur.
 */
#[AsCommand(name: 'app:admin:promouvoir', description: 'Donne le rôle super-admin à un compte')]
final readonly class PromoteAdminCommand
{
    public function __construct(
        private UserRepository $users,
        private AdminAudit $audit,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Adresse e-mail du compte')] string $email): int
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            $io->error(\sprintf('Aucun compte avec l\'adresse %s. Créez-le d\'abord avec app:compte:creer.', $email));

            return Command::FAILURE;
        }
        if ($user->isSuperAdmin()) {
            $io->note(\sprintf('%s est déjà super-admin.', $user->getEmail()));

            return Command::SUCCESS;
        }

        $user->grantSuperAdmin();
        $this->audit->record(null, AdminAction::Promote, $user);
        $this->entityManager->flush();
        $io->success(\sprintf('%s est super-admin. L\'administration est sur /admin, après une connexion par mot de passe.', $user->getEmail()));

        return Command::SUCCESS;
    }
}
