<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La page vitrine accueille le visiteur et mène à l'inscription, à la connexion et à l'aide.
 */
final class HomeTest extends WebTestCase
{
    public function testVisitorSeesTheLandingPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main a[href="/inscription"]');
        self::assertSelectorExists('main a[href="/connexion"]');
        self::assertSelectorExists('main a[href="/aide"]');
        self::assertSelectorTextContains('main', 'Auto Multiple Choice');
    }
}
