<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Print\CopyGenerator;
use App\Tests\Support\LoggedInClientTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Annexes : enregistrées, imprimées à la fin de la copie, renvois cohérents avant la génération. */
final class ExamAppendixTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testAppendixIsPrintedAndReferencesAreChecked(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $token = $this->token($client, 'thermo');
        $question = ['k' => 'q', 'e' => 'D\'après [annexe:programme], que vaut x ?', 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => [['t' => '1', 'ok' => true], ['t' => '2', 'ok' => false]]];
        $appendix = ['k' => 'ann', 'id' => 'programme', 't' => 'Programme officiel', 'x' => 'Extrait du programme de terminale.'];

        $this->put($client, 'thermo', [$question, $appendix], $token);
        self::assertResponseIsSuccessful();

        if (static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            $client->request('GET', '/epreuves/thermo/impression/copie-exemple.pdf');
            self::assertResponseIsSuccessful();
            $text = $this->pdfText((string) $client->getResponse()->getContent());
            if (null !== $text) {
                self::assertStringContainsString('annexe A', $text);
                self::assertStringContainsString('Annexe A', $text);
                self::assertStringContainsString('Extrait du programme', $text);
            }
        }

        // Annexe retirée : le renvoi ne mène plus nulle part, la génération est refusée
        $this->put($client, 'thermo', [$question], $token);
        self::assertResponseIsSuccessful();
        $client->request('GET', '/epreuves/thermo/impression');
        self::assertSelectorTextContains('.alert', 'renvoie à l\'annexe « programme », qui n\'existe pas');
        $client->submitForm('Générer les copies', ['generate_copies_form[copies]' => '2']);
        self::assertResponseRedirects('/epreuves/thermo/impression', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Un renvoi vise une annexe qui n\'existe pas');
    }

    /** Texte du PDF avec pdftotext s'il est installé, sinon null (le PDF reste vérifié par Typst). */
    private function pdfText(string $pdf): ?string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tickly-pdf-');
        file_put_contents($path, $pdf);
        $text = shell_exec('pdftotext '.escapeshellarg($path).' - 2>/dev/null');
        unlink($path);

        return \is_string($text) && '' !== $text ? $text : null;
    }

    private function token(KernelBrowser $client, string $slug): string
    {
        $client->request('GET', '/epreuves/'.$slug.'/questions');
        $json = $client->getCrawler()->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value');
        /** @var array{csrfToken: string} $props */
        $props = json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);

        return $props['csrfToken'];
    }

    /** @param list<array<string, mixed>> $items */
    private function put(KernelBrowser $client, string $slug, array $items, string $token): void
    {
        $client->request('PUT', '/epreuves/'.$slug.'/sujet', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: json_encode(['items' => $items], \JSON_THROW_ON_ERROR));
    }
}
