<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Crée des enseignants en base pour les tests fonctionnels.
 * Chaque appel produit une adresse unique : les tests restent indépendants sans vider la base.
 */
trait TeacherTrait
{
    private static int $teacherCount = 0;

    protected static function createTeacher(string $displayName = 'Mme Durand'): User
    {
        $user = (new User())
            ->setEmail(\sprintf('prof%d-%s@exemple.fr', ++self::$teacherCount, bin2hex(random_bytes(4))))
            ->setDisplayName($displayName)
            ->setPassword('inutile-pour-loginUser');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    protected static function createLoggedInClient(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(self::createTeacher());

        return $client;
    }
}
