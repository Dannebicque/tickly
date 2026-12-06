<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Exam\ExamStep;
use App\Tests\Support\LoggedInClientTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Chaque écran des maquettes répond et respecte les bases d'accessibilité
 * vérifiables sans navigateur. L'audit complet (axe-core) est dans tests/a11y/.
 */
final class PagesTest extends WebTestCase
{
    use LoggedInClientTrait;

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'épreuves' => ['/epreuves'];
        yield 'nouvelle épreuve' => ['/epreuves/nouvelle'];
        yield 'listes d\'élèves' => ['/eleves'];
        yield 'compte' => ['/compte'];
        yield 'design system' => ['/design-system'];
        yield 'connexion' => ['/connexion'];
        yield 'inscription' => ['/inscription'];

        foreach (['derivation', 'r101', 'thermo', 'guerre-froide'] as $slug) {
            foreach (ExamStep::cases() as $step) {
                yield $slug.' / '.$step->value => ['/epreuves/'.$slug.'/'.$step->value];
            }
        }
    }

    #[DataProvider('pages')]
    public function testPageIsAccessibleAtFirstGlance(string $url): void
    {
        $client = \in_array($url, ['/connexion', '/inscription'], true) ? static::createClient() : self::createLoggedInClient();
        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertStringEndsWith('· Tickly', trim($crawler->filter('title')->text()));
        self::assertCount(1, $crawler->filter('h1'), 'Un seul h1 par écran.');
        self::assertCount(1, $crawler->filter('main#main'));
        self::assertCount(1, $crawler->filter('a.skip-link[href="#main"]'));

        // Chaque champ visible a un libellé
        $crawler->filter('input:not([type=hidden]), select, textarea')->each(static function ($field): void {
            $id = $field->attr('id');
            $labelled = $field->attr('aria-label') || $field->closest('label') || ($id && $field->ancestors()->last()->filter('label[for="'.$id.'"]')->count() > 0);
            self::assertTrue((bool) $labelled, \sprintf('Champ sans libellé : %s', $field->outerHtml()));
        });
    }

    public function testHomeRedirectsToExams(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/');

        self::assertResponseRedirects('/epreuves');
    }

    public function testUnknownExamIsNotFound(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/epreuves/inconnue/questions');

        self::assertResponseStatusCodeSame(404);
    }

    public function testStepperMarksCurrentStep(): void
    {
        $client = self::createLoggedInClient();
        $crawler = $client->request('GET', '/epreuves/derivation/scans');

        self::assertSelectorTextContains('.metro a[aria-current="step"]', 'Scans');
        self::assertCount(4, $crawler->filter('.metro li.is-done'));
    }

    public function testNewExamWithoutTitleShowsAccessibleError(): void
    {
        $client = self::createLoggedInClient();
        $client->request('POST', '/epreuves/nouvelle', ['title' => '  ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('input#title[aria-invalid="true"]');
        self::assertSelectorTextContains('#title-error', 'Indiquez un titre');
        self::assertSelectorExists('[role="alert"]');
        self::assertPageTitleContains('Erreur');
    }

    public function testNewExamRedirectsToQuestions(): void
    {
        $client = self::createLoggedInClient();
        $client->request('POST', '/epreuves/nouvelle', ['title' => 'Probabilités, contrôle 3']);

        self::assertResponseRedirects('/epreuves/thermo/questions', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Probabilités, contrôle 3');
    }

    public function testIdentificationConflictCanBeResolved(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/epreuves/derivation/identification');
        self::assertSelectorTextContains('.conflict h2', '22134223');

        $client->request('GET', '/epreuves/derivation/identification?conflit-regle=1');
        self::assertSelectorNotExists('.conflict');
        self::assertSelectorTextContains('[role="status"]', 'Rose Roux');
    }
}
