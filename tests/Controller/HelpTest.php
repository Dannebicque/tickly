<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Exam\ExamStep;
use App\Tests\Support\LoggedInClientTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Aide en ligne : publique, une section par étape, liée depuis chaque étape d'une épreuve.
 */
final class HelpTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testHelpIsPublicWithASectionPerStep(): void
    {
        $client = static::createClient();
        $client->request('GET', '/aide');

        self::assertResponseIsSuccessful();
        foreach (ExamStep::cases() as $step) {
            self::assertSelectorExists('section#etape-'.$step->value.' h2');
            self::assertSelectorExists('.help__toc a[href="#etape-'.$step->value.'"]');
        }
        self::assertSelectorExists('footer a[href="/aide"]');
    }

    public function testEachStepLinksToItsHelp(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        foreach (ExamStep::cases() as $step) {
            $client->request('GET', '/epreuves/derivation/'.$step->value);
            self::assertSelectorExists('.exam-title__help[href="/aide#etape-'.$step->value.'"]', $step->value);
        }
        self::assertSelectorExists('header a[href="/aide"]');
    }
}
