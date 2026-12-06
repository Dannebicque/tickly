<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\TeacherTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityTest extends WebTestCase
{
    use TeacherTrait;

    private const PASSWORD = 'une phrase de passe solide';

    public function testAppScreensRequireAnAccount(): void
    {
        $client = static::createClient();

        foreach (['/epreuves', '/epreuves/derivation/questions', '/eleves', '/compte'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/connexion', message: $url);
        }

        $client->request('GET', '/design-system');
        self::assertResponseIsSuccessful();
    }

    public function testRegisterCreatesAccountAndLogsIn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', [
            'registration_form[displayName]' => 'M. Martin',
            'registration_form[email]' => '  Martin.Inscription@Exemple.fr ',
            'registration_form[plainPassword]' => self::PASSWORD,
        ]);

        self::assertResponseRedirects('/epreuves', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Votre compte est créé');
        self::assertSelectorExists('button:contains("Se déconnecter")');

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'martin.inscription@exemple.fr']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame('M. Martin', $user->getDisplayName());
        self::assertNotSame(self::PASSWORD, $user->getPassword());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));
    }

    public function testRegisterErrorsAreAccessible(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', [
            'registration_form[displayName]' => '',
            'registration_form[email]' => 'pas-une-adresse',
            'registration_form[plainPassword]' => 'court',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorTextContains('[role="alert"]', 'Le formulaire contient 3 erreurs.');
        self::assertSelectorExists('[role="alert"] a[href="#registration_form_email"]');
        self::assertSelectorExists('#registration_form_email[aria-invalid="true"][aria-describedby~="registration_form_email_error1"]');
        self::assertSelectorTextContains('#registration_form_plainPassword_error1', 'au moins 12 caractères');
        self::assertSelectorTextContains('#registration_form_displayName_error1', 'Indiquez votre nom');
    }

    public function testRegisterRefusesAnEmailAlreadyUsed(): void
    {
        $client = static::createClient();
        $existing = self::createTeacher();
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', [
            'registration_form[displayName]' => 'Mme Doublon',
            'registration_form[email]' => strtoupper($existing->getEmail()),
            'registration_form[plainPassword]' => self::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#registration_form_email_error1', 'Un compte existe déjà');
    }

    public function testLoginAndLogout(): void
    {
        $client = static::createClient();
        $user = $this->createTeacherWithPassword();

        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['email' => $user->getEmail(), 'password' => self::PASSWORD]);
        self::assertResponseRedirects('/epreuves');

        $client->followRedirect();
        self::assertResponseIsSuccessful();

        $client->submitForm('Se déconnecter');
        self::assertResponseRedirects('/connexion');
        $client->request('GET', '/epreuves');
        self::assertResponseRedirects('/connexion');
    }

    public function testLoginWithWrongPasswordShowsAnError(): void
    {
        $client = static::createClient();
        $user = $this->createTeacherWithPassword();

        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['email' => $user->getEmail(), 'password' => 'mauvais mot de passe']);
        $client->followRedirect();

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorTextContains('[role="alert"]', 'Adresse e-mail ou mot de passe incorrect.');
        self::assertInputValueSame('email', $user->getEmail());
    }

    private function createTeacherWithPassword(): User
    {
        $user = self::createTeacher();
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        return $user;
    }
}
