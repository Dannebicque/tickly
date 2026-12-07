<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Demo\DemoLoader;
use App\Repository\ExamRepository;
use App\Repository\StudentListRepository;
use App\Repository\UserRepository;
use App\Tests\Support\TeacherTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Supprimer son compte : données en base et fichiers effacés, rien chez les autres enseignants.
 */
final class AccountDeletionTest extends WebTestCase
{
    use TeacherTrait;

    private const string PASSWORD = 'une phrase de passe solide';

    public function testDeleteEverythingAfterThePassword(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $user = self::createTeacher();
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $container->get(DemoLoader::class)->load($user);
        $other = self::createTeacher();
        $container->get(DemoLoader::class)->load($other);
        $container->get(EntityManagerInterface::class)->flush();

        // Fichiers de l'enseignant : copies générées, scans d'une épreuve, dépôt depuis l'accueil
        $exam = $container->get(ExamRepository::class)->findOneByOwnerAndSlug($user, 'derivation');
        $otherExam = $container->get(ExamRepository::class)->findOneByOwnerAndSlug($other, 'derivation');
        self::assertNotNull($exam);
        self::assertNotNull($otherExam);
        $copies = $container->getParameter('app.copies_dir');
        $scans = $container->getParameter('app.scans_dir');
        \assert(\is_string($copies) && \is_string($scans));
        $files = [
            \sprintf('%s/%d.pdf', $copies, $exam->getId()),
            \sprintf('%s/%d/scan.pdf', $scans, $exam->getId()),
            \sprintf('%s/depots/%d/depot.pdf', $scans, $user->getId()),
        ];
        $kept = \sprintf('%s/%d/scan.pdf', $scans, $otherExam->getId());
        $filesystem = new Filesystem();
        foreach ([...$files, $kept] as $file) {
            $filesystem->dumpFile($file, '%PDF');
        }

        $client->loginUser($user);
        $client->request('GET', '/compte');
        $client->clickLink('Supprimer mon compte et toutes mes données');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main ul', '4 épreuves');

        $client->submitForm('Supprimer définitivement mon compte', ['delete_account_form[currentPassword]' => 'pas le bon']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#delete_account_form_currentPassword_error1', 'Le mot de passe est incorrect');
        self::assertNotNull($container->get(UserRepository::class)->find($user->getId()));

        $userId = $user->getId();
        $client->submitForm('Supprimer définitivement mon compte', ['delete_account_form[currentPassword]' => self::PASSWORD]);
        self::assertResponseRedirects('/connexion', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'toutes ses données sont supprimés');
        $client->request('GET', '/epreuves');
        self::assertResponseRedirects('/connexion');

        $container->get(EntityManagerInterface::class)->clear();
        self::assertNull($container->get(UserRepository::class)->find($userId));
        self::assertSame(0, $container->get(ExamRepository::class)->count(['owner' => $userId]));
        self::assertSame(0, $container->get(StudentListRepository::class)->count(['owner' => $userId]));
        foreach ($files as $file) {
            self::assertFileDoesNotExist($file);
        }
        self::assertFileExists($kept);
        self::assertSame(4, $container->get(ExamRepository::class)->count(['owner' => $other->getId()]));
        $filesystem->remove($kept);
    }

    public function testEmptyPasswordIsRefused(): void
    {
        $client = static::createClient();
        $user = self::createTeacher();
        $client->loginUser($user);
        $client->request('GET', '/compte/supprimer');
        $client->submitForm('Supprimer définitivement mon compte');

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorExists('[role="alert"] a[href="#delete_account_form_currentPassword"]');
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->find($user->getId()));
    }

    public function testDeletionNeedsAnAccount(): void
    {
        $client = static::createClient();
        $client->request('GET', '/compte/supprimer');

        self::assertResponseRedirects('/connexion');
    }
}
