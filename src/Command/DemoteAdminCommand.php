<?php

declare(strict_types=1);

namespace App\Command;

use App\Admin\AdminAction;
use App\Admin\AdminAudit;
use App\Admin\UserDirectory;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Retire le rôle super-admin. Refuse de retirer le dernier.
 */
#[AsCommand(name: 'app:admin:retirer', description: 'Retire le rôle super-admin à un compte')]
final readonly class DemoteAdminCommand
{
    public function __construct(
        private UserRepository $users,
        private UserDirectory $directory,
        private AdminAudit $audit,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Adresse e-mail du compte')] string $email): int
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            $io->error(\sprintf('Aucun compte avec l\'adresse %s.', $email));

            return Command::FAILURE;
        }
        if (!$user->isSuperAdmin()) {
            $io->note(\sprintf('%s n\'est pas super-admin.', $user->getEmail()));

            return Command::SUCCESS;
        }
        if ($this->directory->superAdminCount() <= 1) {
            $io->error('C\'est le dernier super-admin : donnez d\'abord le rôle à un autre compte avec app:admin:promouvoir.');

            return Command::FAILURE;
        }

        $user->revokeSuperAdmin();
        $this->audit->record(null, AdminAction::Demote, $user);
        $this->entityManager->flush();
        $io->success(\sprintf('%s n\'est plus super-admin.', $user->getEmail()));

        return Command::SUCCESS;
    }
}
