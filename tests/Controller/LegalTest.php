<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Confidentialité et mentions légales : lisibles sans compte, annoncées à l'inscription et en pied de page.
 */
final class LegalTest extends WebTestCase
{
    public function testVisitorReadsBothPages(): void
    {
        $client = static::createClient();
        $client->request('GET', '/confidentialite');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main table', '6 mois après le dépôt');
        self::assertSelectorTextContains('#information-eleves', 'Informer vos élèves');

        $client->request('GET', '/mentions-legales');
        self::assertResponseIsSuccessful();
        // Rien n'est inventé quand l'instance n'a pas dit qui l'édite
        self::assertSelectorTextContains('main', 'Non renseigné');
    }

    public function testRegistrationLinksToThePrivacyPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');

        self::assertSelectorExists('main a[href="/confidentialite"]');
        self::assertSelectorExists('footer a[href="/confidentialite"]');
        self::assertSelectorExists('footer a[href="/mentions-legales"]');
    }
}
