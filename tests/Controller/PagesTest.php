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
        yield 'modifier une épreuve' => ['/epreuves/derivation/modifier'];
        yield 'supprimer une épreuve' => ['/epreuves/derivation/supprimer'];
        yield 'importer des questions' => ['/epreuves/derivation/importer'];
        yield 'listes d\'élèves' => ['/eleves'];
        yield 'nouvelle liste d\'élèves' => ['/eleves/nouvelle'];
        yield 'identification d\'une copie' => ['/epreuves/derivation/identification/copies/44'];
        yield 'ajuster le barème' => ['/epreuves/derivation/notes/bareme'];
        yield 'déposer des scans' => ['/depots'];
        yield 'compte' => ['/compte'];
        yield 'assistants IA' => ['/compte/assistants'];
        yield 'supprimer le compte' => ['/compte/supprimer'];
        yield 'design system' => ['/design-system'];
        yield 'connexion' => ['/connexion'];
        yield 'inscription' => ['/inscription'];
        yield 'mot de passe oublié' => ['/mot-de-passe-oublie'];
        yield 'aide' => ['/aide'];
        yield 'confidentialité' => ['/confidentialite'];
        yield 'mentions légales' => ['/mentions-legales'];
        yield 'e-mails (développement)' => ['/dev/e-mails'];
        yield 'page vitrine' => ['/'];
        yield 'administration : tableau de bord' => ['/admin'];
        yield 'administration : santé du service' => ['/admin/sante'];
        yield 'administration : inscrits' => ['/admin/inscrits'];
        yield 'administration : inscrits filtrés et triés' => ['/admin/inscrits?q=prof&filtre=actifs&tri=nom&ordre=asc'];
        yield 'administration : journal' => ['/admin/journal'];
        yield 'administration : accès offert filtré' => ['/admin/inscrits?filtre=acces-offert'];

        foreach (['derivation', 'r101', 'thermo', 'guerre-froide'] as $slug) {
            foreach (ExamStep::cases() as $step) {
                yield $slug.' / '.$step->value => ['/epreuves/'.$slug.'/'.$step->value];
            }
        }
    }

    #[DataProvider('pages')]
    public function testPageIsAccessibleAtFirstGlance(string $url): void
    {
        $client = \in_array($url, ['/', '/connexion', '/inscription', '/mot-de-passe-oublie', '/aide', '/dev/e-mails'], true) ? static::createClient() : self::createLoggedInClient(withDemo: true, superAdmin: str_starts_with($url, '/admin'));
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
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/');

        self::assertResponseRedirects('/epreuves');
    }

    public function testUnknownExamIsNotFound(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/inconnue/questions');

        self::assertResponseStatusCodeSame(404);
    }

    public function testStepperMarksCurrentStep(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $crawler = $client->request('GET', '/epreuves/derivation/scans');

        self::assertSelectorTextContains('.metro a[aria-current="step"]', 'Scans');
        self::assertCount(4, $crawler->filter('.metro li.is-done'));
    }

    public function testStepNavLinksPreviousAndNextSteps(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $crawler = $client->request('GET', '/epreuves/derivation/scans');

        $nav = $crawler->filter('nav.step-nav');
        self::assertCount(1, $nav);
        self::assertSame('/epreuves/derivation/impression', $nav->filter('a[rel="prev"]')->attr('href'));
        self::assertSame('/epreuves/derivation/verification', $nav->filter('a[rel="next"]')->attr('href'));
        self::assertStringContainsString('Étape suivante : vérification', $nav->filter('a[rel="next"]')->text());

        // Première et dernière étapes : pas de précédente, puis retour aux épreuves
        $crawler = $client->request('GET', '/epreuves/derivation/questions');
        self::assertCount(0, $crawler->filter('nav.step-nav a[rel="prev"]'));
        $crawler = $client->request('GET', '/epreuves/derivation/notes');
        self::assertCount(0, $crawler->filter('nav.step-nav a[rel="next"]'));
        self::assertSame('/epreuves', $crawler->filter('nav.step-nav .step-nav__next')->attr('href'));
    }
}
