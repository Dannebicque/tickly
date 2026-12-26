<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AssistantAccess;
use App\Entity\AssistantClient;
use App\Entity\User;
use App\Repository\AssistantAccessRepository;
use App\Repository\UserRepository;
use App\Tests\Support\TeacherTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Compte : mot de passe oublié, nom et mot de passe modifiables.
 */
final class AccountTest extends WebTestCase
{
    use TeacherTrait;

    private const string PASSWORD = 'une phrase de passe solide';
    private const string NEW_PASSWORD = 'une autre phrase bien longue';

    public function testForgottenPasswordSendsALinkThatWorksOnce(): void
    {
        $client = static::createClient();
        $user = $this->teacherWithPassword();

        $client->request('GET', '/connexion');
        $client->clickLink('Mot de passe oublié ?');
        $client->submitForm('Recevoir le lien', ['password_reset_request_form[email]' => strtoupper($user->getEmail())]);
        self::assertResponseRedirects('/connexion', 303);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $user->getEmail());
        self::assertSame(1, preg_match('#https?://[^/]+(/mot-de-passe/lien/[A-Za-z0-9_-]+)#', (string) $email->getTextBody(), $match));
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Si un compte existe');

        // Le lien passe en session et disparaît de l'adresse
        $client->request('GET', $match[1]);
        self::assertResponseRedirects('/mot-de-passe/nouveau');
        $client->followRedirect();
        self::assertSelectorTextContains('.lead', $user->getEmail());
        $this->connectAssistant($user);

        $client->submitForm('Enregistrer le mot de passe', ['new_password_form[plainPassword]' => 'court']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'au moins 12 caractères');

        $client->submitForm('Enregistrer le mot de passe', ['new_password_form[plainPassword]' => self::NEW_PASSWORD]);
        self::assertResponseRedirects('/connexion', 303);
        self::assertTrue($this->passwordIs($user, self::NEW_PASSWORD));
        $this->assertNoAssistant($user);

        // Le lien ne sert qu'une fois
        $client->request('GET', $match[1]);
        $client->followRedirect();
        self::assertResponseStatusCodeSame(410);
        self::assertAnySelectorTextContains('.alert', "Ce lien n'est plus valable");
        self::assertSelectorExists('a[href="/mot-de-passe-oublie"]');
    }

    public function testUnknownAddressGetsTheSameAnswerWithoutEmail(): void
    {
        $client = static::createClient();
        $client->request('GET', '/mot-de-passe-oublie');
        $client->submitForm('Recevoir le lien', ['password_reset_request_form[email]' => 'personne@exemple.fr']);

        self::assertResponseRedirects('/connexion', 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Si un compte existe pour personne@exemple.fr');
    }

    public function testExpiredOrForgedLinkIsRefused(): void
    {
        $client = static::createClient();
        $user = $this->teacherWithPassword();
        $user->requestPasswordReset(hash('sha256', 'jeton-expire'), new \DateTimeImmutable('-1 minute'));
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach (['jeton-expire', 'jeton-invente'] as $token) {
            $client->request('GET', '/mot-de-passe/lien/'.$token);
            $client->followRedirect();
            self::assertResponseStatusCodeSame(410);
            self::assertSelectorNotExists('form.auth__form');
        }
    }

    public function testRequestErrorsAreAccessible(): void
    {
        $client = static::createClient();
        $client->request('GET', '/mot-de-passe-oublie');
        $client->submitForm('Recevoir le lien', ['password_reset_request_form[email]' => 'pas-une-adresse']);

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorExists('[role="alert"] a[href="#password_reset_request_form_email"]');
    }

    public function testChangeNameAndPassword(): void
    {
        $client = static::createClient();
        $user = $this->teacherWithPassword();
        $client->loginUser($user);

        $client->request('GET', '/compte');
        $client->submitForm('Enregistrer le nom', ['profile[displayName]' => 'M. Nouveau']);
        self::assertResponseRedirects('/compte', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Votre nom est enregistré');

        $client->submitForm('Changer le mot de passe', ['password[currentPassword]' => 'pas le bon', 'password[plainPassword]' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorTextContains('#password_currentPassword_error1', 'Le mot de passe actuel est incorrect');

        $this->connectAssistant($user);
        $client->submitForm('Changer le mot de passe', ['password[currentPassword]' => self::PASSWORD, 'password[plainPassword]' => self::NEW_PASSWORD]);
        self::assertResponseRedirects('/compte', 303);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="status"]', 'Votre mot de passe est changé');
        $this->assertNoAssistant($user);

        $saved = static::getContainer()->get(UserRepository::class)->find($user->getId());
        self::assertInstanceOf(User::class, $saved);
        self::assertSame('M. Nouveau', $saved->getDisplayName());
        self::assertTrue($this->passwordIs($saved, self::NEW_PASSWORD));
    }

    public function testEmptyNameIsRefused(): void
    {
        $client = static::createClient();
        $client->loginUser($this->teacherWithPassword());
        $client->request('GET', '/compte');
        $client->submitForm('Enregistrer le nom', ['profile[displayName]' => ' ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#profile_displayName_error1', 'Indiquez votre nom');
    }

    /** Un assistant IA a accès au compte : changer le mot de passe doit le lui retirer. */
    private function connectAssistant(User $user): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $assistant = new AssistantClient('Claude', ['https://claude.ai/retour']);
        $access = new AssistantAccess($entityManager->getReference(User::class, $user->getId()), $assistant, hash('sha256', uniqid('', true)), new \DateTimeImmutable(), 'https://claude.ai/retour', str_repeat('x', 43));
        $access->activate(new \DateTimeImmutable());
        $entityManager->persist($assistant);
        $entityManager->persist($access);
        $entityManager->flush();
        self::assertCount(1, static::getContainer()->get(AssistantAccessRepository::class)->activeOf($user));
    }

    private function assertNoAssistant(User $user): void
    {
        self::assertSame([], static::getContainer()->get(AssistantAccessRepository::class)->activeOf($user));
    }

    private function teacherWithPassword(): User
    {
        $user = self::createTeacher();
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        return $user;
    }

    private function passwordIs(User $user, string $password): bool
    {
        $fresh = static::getContainer()->get(UserRepository::class)->find($user->getId());
        \assert($fresh instanceof User);

        return static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($fresh, $password);
    }
}
