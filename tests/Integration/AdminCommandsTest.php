<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Admin\AdminAction;
use App\Admin\AdminAudit;
use App\Entity\User;
use App\Repository\AdminAuditEntryRepository;
use App\Repository\UserRepository;
use App\Tests\Support\TeacherTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Le rôle super-admin se donne et se retire en console seulement, et chaque fois au journal.
 */
final class AdminCommandsTest extends KernelTestCase
{
    use TeacherTrait;

    public function testPromoteThenDemoteKeepsTheLastSuperAdmin(): void
    {
        self::bootKernel();
        $this->demoteEveryone();
        $first = self::createTeacher();
        $second = self::createTeacher();

        self::assertSame(Command::SUCCESS, $this->runCommand('app:admin:promouvoir', $first->getEmail()));
        self::assertTrue($this->reload($first)->isSuperAdmin());
        self::assertContains('ROLE_SUPER_ADMIN', $this->reload($first)->getRoles());

        // Le dernier super-admin ne peut pas être retiré
        self::assertSame(Command::FAILURE, $this->runCommand('app:admin:retirer', $first->getEmail(), $output));
        self::assertStringContainsString('dernier super-admin', $output);
        self::assertTrue($this->reload($first)->isSuperAdmin());

        self::assertSame(Command::SUCCESS, $this->runCommand('app:admin:promouvoir', $second->getEmail()));
        self::assertSame(Command::SUCCESS, $this->runCommand('app:admin:retirer', $first->getEmail()));
        self::assertFalse($this->reload($first)->isSuperAdmin());

        $entries = static::getContainer()->get(AdminAuditEntryRepository::class)->forTarget($this->reload($first));
        self::assertSame([AdminAction::Demote, AdminAction::Promote], array_map(static fn ($e) => $e->getAction(), $entries));
        self::assertSame(AdminAudit::CONSOLE, $entries[0]->getActorLabel());
        self::assertNull($entries[0]->getActor());
    }

    public function testUnknownAccountIsRefused(): void
    {
        self::bootKernel();
        self::assertSame(Command::FAILURE, $this->runCommand('app:admin:promouvoir', 'personne@exemple.fr', $output));
        self::assertStringContainsString('app:compte:creer', $output);
    }

    public function testAuditSurvivesTheDeletionOfTheAccount(): void
    {
        self::bootKernel();
        $user = self::createTeacher();
        $email = $user->getEmail();
        self::assertSame(Command::SUCCESS, $this->runCommand('app:admin:promouvoir', $email));

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->remove($this->reload($user));
        $entityManager->flush();
        $entityManager->clear();

        $entry = static::getContainer()->get(AdminAuditEntryRepository::class)->findOneBy(['targetEmail' => $email]);
        self::assertNotNull($entry);
        self::assertNull($entry->getTarget());
    }

    private function runCommand(string $command, string $email, ?string &$output = null): int
    {
        $tester = new CommandTester((new Application(self::$kernel))->find($command));
        $status = $tester->execute(['email' => $email]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        return $status;
    }

    private function reload(User $user): User
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $fresh = static::getContainer()->get(UserRepository::class)->find($user->getId());
        self::assertInstanceOf(User::class, $fresh);

        return $fresh;
    }

    /** Les autres tests laissent des super-admins en base : on part de zéro. */
    private function demoteEveryone(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach (static::getContainer()->get(UserRepository::class)->findAll() as $user) {
            $user->revokeSuperAdmin();
        }
        $entityManager->flush();
    }
}
