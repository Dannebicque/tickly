<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\TeacherTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mime\Email;

/**
 * Confirmation de l'adresse e-mail : lien envoyé à l'inscription, nouvel envoi depuis le compte.
 */
final class EmailVerificationTest extends WebTestCase
{
    use TeacherTrait;

    public function testRegistrationSendsALinkThatConfirmsTheAddress(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', [
            'registration_form[displayName]' => 'Mme Lien',
            'registration_form[email]' => 'lien.confirmation@exemple.fr',
            'registration_form[plainPassword]' => 'une phrase de passe solide',
        ]);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#https?://[^/\s]+(/verifier-adresse/\d+\?\S+)#', (string) $email->getTextBody(), $match));

        $client->followRedirect();
        self::assertAnySelectorTextContains('[role="status"]', 'Un lien pour confirmer votre adresse est parti');
        self::assertSelectorTextContains('.email-banner', 'Confirmez votre adresse lien.confirmation@exemple.fr');

        $client->request('GET', $match[1]);
        self::assertResponseRedirects('/epreuves', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'est confirmée');
        self::assertSelectorNotExists('.email-banner');
        self::assertTrue($this->user('lien.confirmation@exemple.fr')->isEmailVerified());
    }

    public function testForgedExpiredOrStaleLinksAreRefused(): void
    {
        $client = static::createClient();
        $user = self::createTeacher();
        $signer = static::getContainer()->get(UriSigner::class);
        $base = 'http://localhost/verifier-adresse/'.$user->getId().'?adresse=';
        $hash = substr(hash('sha256', $user->getEmail()), 0, 16);

        $links = [
            'inventé' => $base.$hash,
            'expiré' => $signer->sign($base.$hash, new \DateTimeImmutable('-1 day')),
            'autre adresse' => $signer->sign($base.substr(hash('sha256', 'ancienne@exemple.fr'), 0, 16), new \DateInterval('P1D')),
        ];
        foreach ($links as $case => $link) {
            $client->request('GET', $link);
            self::assertResponseStatusCodeSame(410, $case);
            self::assertSelectorTextContains('.alert', "Ce lien n'est plus valable");
        }
        self::assertFalse($this->user($user->getEmail())->isEmailVerified());

        $client->request('GET', $signer->sign($base.$hash, new \DateInterval('P1D')));
        self::assertResponseRedirects('/connexion', 303);
        self::assertTrue($this->user($user->getEmail())->isEmailVerified());
    }

    public function testResendFromTheAccountIsLimited(): void
    {
        $client = static::createClient();
        $user = self::createTeacher();
        $client->loginUser($user);

        $client->request('GET', '/compte');
        self::assertSelectorTextContains('.identity', 'à confirmer');
        $client->submitForm('Renvoyer le lien');
        self::assertResponseRedirects('/compte', 303);
        self::assertEmailCount(1);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Un nouveau lien est parti');

        $client->submitForm('Renvoyer le lien');
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Patientez deux minutes');
    }

    public function testVerifiedAccountsSeeNoBanner(): void
    {
        $client = static::createClient();
        $user = self::createTeacher();
        $user->markEmailVerified();
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $client->loginUser($user);

        $client->request('GET', '/epreuves');
        self::assertSelectorNotExists('.email-banner');
        $client->request('GET', '/compte');
        self::assertSelectorTextContains('.identity', 'confirmée');
    }

    private function user(string $email): User
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        \assert($user instanceof User);

        return $user;
    }
}
