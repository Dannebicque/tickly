<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Mail\MailPreviews;
use App\Tests\Support\TeacherTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * E-mails : gabarit commun (accessibilité, rigueur, pas de pistage), version texte,
 * en-têtes à l'envoi et prévisualisation en développement.
 */
final class MailTest extends WebTestCase
{
    use TeacherTrait;

    /** @return iterable<string, array{string}> */
    public static function emails(): iterable
    {
        foreach (array_keys(MailPreviews::catalog()) as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('emails')]
    public function testHtmlFollowsTheCommonLayout(string $name): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/dev/e-mails/'.$name);
        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        // Langue, titre du document = objet, un seul titre de niveau 1
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertSame('fr', $crawler->filter('[role="article"]')->attr('lang'));
        self::assertNotSame('', trim($crawler->filter('title')->text()));
        self::assertSame($crawler->filter('title')->text(), $crawler->filter('[role="article"]')->attr('aria-label'));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertStringContainsString('<meta name="color-scheme" content="light dark">', $html);

        // Tableaux de mise en page ignorés des lecteurs d'écran, images avec texte de remplacement
        $crawler->filter('table')->each(static fn (Crawler $table) => self::assertSame('presentation', $table->attr('role')));
        $crawler->filter('img')->each(static fn (Crawler $img) => self::assertNotNull($img->attr('alt')));

        // Aucune ressource distante : pas de pixel de suivi, pas de police ni d'image hébergée
        $crawler->filter('img')->each(static fn (Crawler $img) => self::assertStringStartsWith('data:image/png;base64,', (string) $img->attr('src')));
        self::assertStringNotContainsString('<link', $html);
        self::assertStringNotContainsString('@import', $html);
        self::assertStringNotContainsString('<script', $html);

        // Styles incorporés aux balises (messageries qui retirent <style>), mode sombre gardé dans <style>
        self::assertStringContainsString('background-color: #5b2fc9', $html);
        self::assertStringContainsString('@media (prefers-color-scheme:dark)', $html);

        // Pré-en-tête, raison de réception, sorte de message
        self::assertNotSame('', trim($crawler->filter('.preheader')->text()));
        self::assertStringContainsString('Vous recevez ce message parce qu', $crawler->filter('.footer')->text());
        self::assertStringContainsString('message de service', $crawler->filter('.footer')->text());
        self::assertStringContainsString('Pas de pixel de suivi', $crawler->filter('.footer')->text());

        // Un bouton d'action, avec le même lien que dans la version texte
        $button = $crawler->filter('a.button');
        self::assertCount(1, $button);
        $client->request('GET', '/dev/e-mails/'.$name.'.txt');
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertStringContainsString((string) $button->attr('href'), (string) $client->getResponse()->getContent());
    }

    #[DataProvider('emails')]
    public function testTextVersionSaysTheSame(string $name): void
    {
        $client = static::createClient();
        $client->request('GET', '/dev/e-mails/'.$name.'.txt');
        $text = (string) $client->getResponse()->getContent();

        self::assertStringContainsString('Bonjour Claire Martin,', $text);
        self::assertStringContainsString("L'équipe Tickly", $text);
        self::assertStringContainsString('Vous recevez ce message parce qu', $text);
        self::assertStringNotContainsString('<', $text);
        self::assertStringNotContainsString('&#', $text);
        self::assertDoesNotMatchRegularExpression('/\n{3,}/', $text, 'Pas plus d\'une ligne vide d\'affilée.');
    }

    public function testSensitiveLinksSayHowLongTheyLastAndWhatToDoIfUnexpected(): void
    {
        $client = static::createClient();
        foreach (['password_reset' => ['Valable 60 minutes', 'Vous n\'avez rien demandé ?'], 'email_verification' => ['Valable 7 jours', 'Vous n\'avez pas créé de compte ?']] as $name => $expected) {
            $crawler = $client->request('GET', '/dev/e-mails/'.$name);
            foreach ($expected as $text) {
                self::assertStringContainsString($text, $crawler->filter('.card')->text());
            }
            // Lien de repli en clair, sous le bouton
            self::assertSame($crawler->filter('a.button')->attr('href'), $crawler->filter('a.fallback-link')->text());
        }
    }

    public function testSentEmailHasSenderHeadersLogoAndTextPart(): void
    {
        $client = static::createClient();
        $user = self::createTeacher();
        $client->request('GET', '/mot-de-passe-oublie');
        $client->submitForm('Recevoir le lien', ['password_reset_request_form[email]' => $user->getEmail()]);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHeaderSame($email, 'Subject', 'Choisissez un nouveau mot de passe Tickly');
        self::assertEmailAddressContains($email, 'From', 'ne-pas-repondre@tickly.localhost');
        self::assertEmailHeaderSame($email, 'Auto-Submitted', 'auto-generated');
        self::assertFalse($email->getHeaders()->has('List-Unsubscribe'), 'Un e-mail de service n\'a pas de désinscription.');
        self::assertFalse($email->getHeaders()->has('Reply-To'), 'MAILER_REPLY_TO est vide.');

        // Multipart : HTML et texte, symbole joint au message (pas d'image distante)
        self::assertNotEmpty($email->getTextBody());
        self::assertStringContainsString('<title>Choisissez un nouveau mot de passe Tickly</title>', (string) $email->getHtmlBody());
        $inline = array_values(array_filter($email->getAttachments(), static fn (DataPart $part): bool => $part->hasContentId()));
        self::assertCount(1, $inline);
        self::assertStringContainsString('src="cid:'.$inline[0]->getContentId().'"', (string) $email->getHtmlBody());
    }

    public function testPreviewIndexListsEveryEmail(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/dev/e-mails');

        self::assertResponseIsSuccessful();
        self::assertCount(\count(MailPreviews::catalog()), $crawler->filter('tbody tr'));
        // Mentions vides en test : la page le signale
        self::assertSelectorTextContains('.alert', 'TICKLY_PUBLISHER_NAME');
    }
}
