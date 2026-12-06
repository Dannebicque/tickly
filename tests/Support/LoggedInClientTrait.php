<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Demo\DemoLoader;
use App\Entity\User;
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

    /**
     * Avec $withDemo, le compte reçoit les épreuves d'exemple (derivation, thermo…).
     *
     * @param-out User $teacher l'enseignant connecté
     */
    protected static function createLoggedInClient(bool $withDemo = false, ?User &$teacher = null): KernelBrowser
    {
        $client = static::createClient();
        $teacher = self::createTeacher();
        if ($withDemo) {
            static::getContainer()->get(DemoLoader::class)->load($teacher);
        }
        $client->loginUser($teacher);

        return $client;
    }
}
