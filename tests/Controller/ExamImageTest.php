<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamImages;
use App\Print\CopyGenerator;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Images dans le sujet : envoi, texte alternatif obligatoire, impression, duplication. */
final class ExamImageTest extends WebTestCase
{
    use LoggedInClientTrait;

    /** PNG de 1 × 1 pixel */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function testUploadThenUseInTheSubject(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        [, $token] = $this->editor($client, 'thermo');
        $items = [['k' => 'q', 'e' => 'Lisez le graphique.', 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => [['t' => 'Croissante', 'ok' => true], ['t' => 'Décroissante', 'ok' => false]]]];

        $this->upload($client, 'thermo', $token, self::file(base64_decode(self::PNG), 'courbe.png'));
        self::assertResponseIsSuccessful();
        $name = $this->json($client)['name'];
        self::assertIsString($name);
        self::assertMatchesRegularExpression('/^[a-f0-9]{16}\.png$/', $name);

        // L'aperçu de l'éditeur la montre
        $client->request('GET', '/epreuves/thermo/images/'.$name);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');

        // Sans texte alternatif : refusé, rien n'est enregistré
        $q = 0;
        $items[$q]['e'] .= "\n![](".$name.')';
        $this->put($client, 'thermo', $items, $token);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('texte alternatif', (string) $this->json($client)['error']);

        // Image qui n'a pas été envoyée pour cette épreuve : refusée
        $items[$q]['e'] = 'Voir ![Une courbe](0123456789abcdef.png)';
        $this->put($client, 'thermo', $items, $token);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('introuvable', (string) $this->json($client)['error']);

        $items[$q]['e'] = "Lisez le graphique.\n![Courbe de f, croissante puis décroissante](".$name.')';
        $this->put($client, 'thermo', $items, $token);
        self::assertResponseIsSuccessful();

        // Le texte de l'éditeur connaît les images de l'épreuve
        $client->request('GET', '/epreuves/thermo/questions');
        self::assertStringContainsString($name, (string) $client->getCrawler()->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value'));

        // Imprimée sur la copie et dans le corrigé
        if (static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            $client->request('GET', '/epreuves/thermo/impression/copie-exemple.pdf');
            self::assertResponseIsSuccessful();
            self::assertMatchesRegularExpression('#/Subtype\s*/Image#', (string) $client->getResponse()->getContent());
        }

        // Une épreuve dupliquée garde ses images ; supprimée, elle les retire
        $client->request('GET', '/epreuves/thermo/modifier');
        $client->submitForm('Dupliquer l\'épreuve');
        $slug = basename(\dirname((string) $client->getResponse()->headers->get('Location')));
        $images = static::getContainer()->get(ExamImages::class);
        $copy = $this->exam($teacher, $slug);
        self::assertSame([$name], $images->names($copy));

        $client->request('GET', '/epreuves/'.$slug.'/supprimer');
        $client->submitForm('Supprimer définitivement l\'épreuve', ['delete_exam_form[title]' => $copy->getTitle()]);
        self::assertSame([], $images->names($copy));
    }

    public function testOnlyPngAndJpegOfReasonableSize(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        [, $token] = $this->editor($client, 'thermo');

        $this->upload($client, 'thermo', $token, self::file('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'x.svg'));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('PNG ou JPEG', (string) $this->json($client)['error']);

        // En-tête PNG annonçant 5000 pixels de large
        $wide = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 5000, 10)."\x08\x06\x00\x00\x00".pack('N', 0);
        $this->upload($client, 'thermo', $token, self::file($wide, 'large.png'));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('4000 pixels', (string) $this->json($client)['error']);

        $this->upload($client, 'thermo', 'jeton-invalide', self::file(base64_decode(self::PNG), 'a.png'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnotherTeachersImagesAreNotFound(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        [, $token] = $this->editor($client, 'thermo');
        $this->upload($client, 'thermo', $token, self::file(base64_decode(self::PNG), 'a.png'));
        $name = (string) $this->json($client)['name'];

        $client->loginUser(self::createTeacher());
        $client->request('GET', '/epreuves/thermo/images/'.$name);
        self::assertResponseStatusCodeSame(404);
    }

    private static function file(string $content, string $original): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tickly-image-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $original, null, null, true);
    }

    private function upload(KernelBrowser $client, string $slug, string $token, UploadedFile $file): void
    {
        $client->request('POST', '/epreuves/'.$slug.'/images', files: ['image' => $file], server: ['HTTP_X_CSRF_TOKEN' => $token, 'HTTP_ACCEPT' => 'application/json']);
    }

    /** @return array{0: list<array<string, mixed>>, 1: string} */
    private function editor(KernelBrowser $client, string $slug): array
    {
        $client->request('GET', '/epreuves/'.$slug.'/questions');
        $json = $client->getCrawler()->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value');
        /** @var array{subject: list<array<string, mixed>>, csrfToken: string} $props */
        $props = json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);

        return [$props['subject'], $props['csrfToken']];
    }

    /** @param list<array<string, mixed>> $items */
    private function put(KernelBrowser $client, string $slug, array $items, string $token): void
    {
        $client->request('PUT', '/epreuves/'.$slug.'/sujet', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: json_encode(['items' => $items], \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function json(KernelBrowser $client): array
    {
        /* @var array<string, mixed> */
        return json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function exam(User $teacher, string $slug): Exam
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, $slug);
        self::assertInstanceOf(Exam::class, $exam);

        return $exam;
    }
}
