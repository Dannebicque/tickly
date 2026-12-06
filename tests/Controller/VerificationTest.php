<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Entity\User;
use App\Exam\ExamStep;
use App\Repository\ExamRepository;
use App\Tests\Support\FakeScanReader;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Étape Vérification : points à trancher construits à partir des pages lues
 * (scans d'exemple du compte de démonstration), décisions enregistrées, image des pages.
 */
final class VerificationTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string URL = '/epreuves/derivation/verification';

    public function testQueueComesFromTheScans(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $props = $this->props($client);

        self::assertSame(
            [[17, 'box', 'box:1'], [23, 'several', 'q:1'], [31, 'id', 'id'], [34, 'box', 'box:0']],
            array_map(static fn (array $c): array => [$c['copy'], $c['type'], $c['key']], $props['cases']),
        );
        $id = $props['cases'][2];
        self::assertSame('2213?087', $id['read']);
        self::assertSame(8, $id['digits']);
        self::assertSame([0, 2], $props['cases'][1]['answers']);
        self::assertSame(24, $props['cases'][0]['fill']);
        self::assertNull($props['cases'][0]['image']);
        // Extrait : les cases de la question, avec une marge, au moins 70 mm de large
        self::assertEquals(['x' => 24.0, 'y' => 114.0, 'w' => 70.0, 'h' => 16.6], $props['cases'][0]['region']);
        self::assertEquals([['x' => 44.0, 'y' => 120.0, 'w' => 4.6, 'h' => 4.6]], $props['cases'][0]['marks']);
        // Pastille de la ligne d'étapes et plus d'avertissement « données d'exemple »
        self::assertSelectorTextContains('.metro', '4 points à traiter');
        self::assertSelectorNotExists('.alert:contains("données d\'exemple")');
    }

    public function testDecisionsAreSavedUntilEverythingIsDecided(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $props = $this->props($client);
        [$box, $several, $id, $other] = array_column($props['cases'], 'id');

        self::assertSame(3, $this->decide($client, $props, $box, true)['pending']);
        self::assertSame(3, $this->decide($client, $props, $box, false)['pending'], 'Une décision se corrige.');
        self::assertSame(2, $this->decide($client, $props, $several, null)['pending']);
        self::assertSame(1, $this->decide($client, $props, $other, true)['pending']);
        self::assertFalse($this->exam($teacher)->isDone(ExamStep::Verification));
        self::assertSame(0, $this->decide($client, $props, $id, '22134087')['pending']);
        self::assertTrue($this->exam($teacher)->isDone(ExamStep::Verification));

        $cases = $this->props($client)['cases'];
        self::assertSame([false, null, '22134087', true], array_column($cases, 'decision'));
        self::assertSame([true, true, true, true], array_column($cases, 'decided'));
        self::assertSelectorTextContains('.metro', 'Vérification , terminée');
    }

    public function testInvalidDecisionsAreRefused(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $props = $this->props($client);
        [$box, $several, $id] = array_column($props['cases'], 'id');

        $this->decide($client, $props, $id, '2213');
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Le numéro d\'élève compte 8 chiffres.', $this->json($client)['error']);
        $this->decide($client, $props, $several, 1);
        self::assertResponseStatusCodeSame(422);
        $this->decide($client, $props, $box, 'oui');
        self::assertResponseStatusCodeSame(422);
        $this->decide($client, $props, '999999-box:1', true);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', (string) $props['decideUrl'], server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $props['csrfToken']], content: '{pas du JSON');
        self::assertResponseStatusCodeSame(400);
        $this->decide($client, ['csrfToken' => 'faux'] + $props, $box, true);
        self::assertResponseStatusCodeSame(403);
        self::assertStringContainsString('La page a expiré', $this->json($client)['error']);
    }

    public function testAnotherTeacherCannotDecide(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $props = $this->props($client);

        // Même identifiant de point, épreuve « derivation » d'un autre enseignant : introuvable chez lui
        $client->loginUser($other = self::createTeacher('M. Martin'));
        static::getContainer()->get(\App\Demo\DemoLoader::class)->load($other);
        $props['csrfToken'] = $this->props($client)['csrfToken'];
        $this->decide($client, $props, $props['cases'][0]['id'], true);
        self::assertResponseStatusCodeSame(404);
    }

    public function testPageImageIsServedToItsTeacherOnly(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $exam = $this->exam($teacher);
        $exam->markCopiesGenerated();
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        (new Filesystem())->dumpFile(\sprintf('%s/%d.layout.json', static::getContainer()->getParameter('app.copies_dir'), $exam->getId()), '{"boxes": [], "copies": []}');

        FakeScanReader::willReturn([[
            'filePage' => 1, 'status' => 'ok', 'copy' => 3, 'page' => 1, 'image' => '1-1.png',
            'boxes' => [['kind' => 'answer', 'x' => 30, 'y' => 50, 'size' => 4.6, 'question' => 2, 'answer' => 0, 'type' => 'u', 'fill' => 0.2, 'state' => 'doubtful', 'confidence' => 0.3]],
            'review' => [['reason' => 'doubtful', 'kind' => 'answer', 'question' => 2, 'answer' => 0]],
        ]]);
        $crawler = $client->request('GET', '/epreuves/derivation/scans');
        $token = $crawler->filter('input[name="scan_upload_form[_token]"]')->attr('value');
        $pdf = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($pdf, "%PDF-1.4\n%%EOF\n");
        $client->request('POST', '/epreuves/derivation/scans', ['scan_upload_form' => ['_token' => $token]], ['scan_upload_form' => ['files' => [new UploadedFile($pdf, 'salle-C.pdf', 'application/pdf', null, true)]]]);
        self::assertResponseRedirects();
        self::assertStringEndsWith('/pages/'.$this->uploadedFile($exam)->getId(), (string) FakeScanReader::$calls[0]['images']);

        $case = array_values(array_filter($this->props($client)['cases'], static fn (array $c): bool => 3 === $c['copy']))[0];
        self::assertIsString($case['image']);
        $client->request('GET', $case['image']);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertSame(FakeScanReader::PNG, $client->getInternalResponse()->getContent());

        $client->loginUser(self::createTeacher('M. Martin'));
        $client->request('GET', $case['image']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testNothingToVerifyBeforeTheScans(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/thermo/verification');

        self::assertSelectorTextContains('.empty', 'Rien à vérifier pour l\'instant');
    }

    /** @return array<string, mixed> */
    private function props(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', self::URL);
        self::assertResponseIsSuccessful();
        $props = json_decode((string) $crawler->filter('[data-symfony--ux-vue--vue-component-value="VerificationQueue"]')->attr('data-symfony--ux-vue--vue-props-value'), true);
        self::assertIsArray($props);

        return $props;
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private function decide(KernelBrowser $client, array $props, string $case, mixed $value): array
    {
        $client->request('POST', (string) $props['decideUrl'], server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $props['csrfToken'],
        ], content: json_encode(['case' => $case, 'value' => $value], \JSON_THROW_ON_ERROR));

        return $this->json($client);
    }

    /** @return array<string, mixed> */
    private function json(KernelBrowser $client): array
    {
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }

    private function uploadedFile(Exam $exam): ScanFile
    {
        $file = static::getContainer()->get(EntityManagerInterface::class)->getRepository(ScanFile::class)->findOneBy(['exam' => $exam, 'originalName' => 'salle-C.pdf']);
        self::assertNotNull($file);

        return $file;
    }

    private function exam(User $owner): Exam
    {
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, 'derivation');
        self::assertNotNull($exam);
        static::getContainer()->get(EntityManagerInterface::class)->refresh($exam);

        return $exam;
    }
}
