<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Crée un compte depuis la ligne de commande : premier compte d'une instance
 * auto-hébergée, compte de démonstration pour l'audit d'accessibilité.
 */
#[AsCommand(name: 'app:compte:creer', description: 'Crée un compte enseignant')]
final readonly class CreateUserCommand
{
    public function __construct(
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse e-mail du compte')] string $email,
        #[Option('Nom affiché')] string $nom = 'Enseignant',
        #[Option('Mot de passe (demandé s\'il est absent)', name: 'mot-de-passe')] ?string $motDePasse = null,
        #[Option('Ne rien faire si le compte existe déjà', name: 'si-absent')] bool $siAbsent = false,
    ): int {
        $user = (new User())->setEmail($email)->setDisplayName($nom);
        // Compte créé par un administrateur : l'adresse est tenue pour confirmée
        $user->markEmailVerified();

        if (null !== $this->users->findOneBy(['email' => $user->getEmail()])) {
            if ($siAbsent) {
                $io->note(\sprintf('Le compte %s existe déjà.', $user->getEmail()));

                return Command::SUCCESS;
            }
            $io->error(\sprintf('Le compte %s existe déjà.', $user->getEmail()));

            return Command::FAILURE;
        }

        $password = $motDePasse ?? (string) $io->askHidden('Mot de passe');
        if (mb_strlen($password) < RegistrationFormType::PASSWORD_MIN_LENGTH) {
            $io->error(\sprintf('Le mot de passe doit contenir au moins %d caractères.', RegistrationFormType::PASSWORD_MIN_LENGTH));

            return Command::FAILURE;
        }

        $violations = $this->validator->validate($user);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error((string) $violation->getMessage());
            }

            return Command::FAILURE;
        }

        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(\sprintf('Compte %s créé.', $user->getEmail()));

        return Command::SUCCESS;
    }
}
