<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Client de test connecté avec un nouvel enseignant.
 *
 * @phpstan-require-extends WebTestCase
 */
trait LoggedInClientTrait
{
    use TeacherTrait;

    protected static function createLoggedInClient(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(self::createTeacher());

        return $client;
    }
}
