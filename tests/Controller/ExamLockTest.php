<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Entity\User;
use App\Exam\ExamLock;
use App\Repository\ExamRepository;
use App\Repository\ScanFileRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Copies générées : le sujet et la mise en page ne bougent plus, côté serveur ;
 * corrigé et barème restent permis, avec confirmation une fois des scans déposés.
 */
final class ExamLockTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testPrintedSubjectIsLockedButTheAnswerKeyIsNot(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation');
        [$items, $token] = $this->editor($client, 'derivation');
        self::assertSelectorTextContains('.lock-notice', 'Sujet verrouillé');

        // Un énoncé modifié : refusé, rien n'est enregistré
        $changed = $items;
        $changed[$this->firstQuestion($items)]['e'] = 'Énoncé réécrit après l\'impression';
        $this->put($client, 'derivation', $changed, $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('locked', $this->json($client)['code'] ?? null);
        self::assertStringNotContainsString('réécrit', $this->subject($teacher));

        // Une réponse ajoutée : refusée aussi
        $changed = $items;
        $changed[$this->firstQuestion($items)]['a'][] = ['t' => 'Nouvelle réponse', 'ok' => false];
        $this->put($client, 'derivation', $changed, $token);
        self::assertResponseStatusCodeSame(409);

        // Corriger le corrigé et le barème : permis, les copies restent valables
        $fixed = $items;
        $q = $this->firstQuestion($items);
        $fixed[$q]['a'][0]['ok'] = !$fixed[$q]['a'][0]['ok'];
        $fixed[$q]['s'] = 'juste=2, faux=-1';
        $this->put($client, 'derivation', $fixed, $token);
        self::assertResponseIsSuccessful();
        $exam = $this->exam($teacher, 'derivation');
        self::assertNotNull($exam->getCopiesGeneratedAt());
        self::assertContains('juste=2, faux=-1', array_map(static fn ($question): string => $question->getScoring(), $exam->getQuestions()));
    }

    public function testWithScansTheNewGradingMustBeConfirmed(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation', withScan: true);
        [$items, $token] = $this->editor($client, 'derivation');
        self::assertSelectorTextContains('.lock-notice', 'Des scans sont déposés');
        self::assertSelectorNotExists('.lock-notice__unlock');

        $fixed = $items;
        $q = $this->firstQuestion($items);
        $fixed[$q]['a'][0]['ok'] = !$fixed[$q]['a'][0]['ok'];
        $this->put($client, 'derivation', $fixed, $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => ExamLock::REGRADE_MESSAGE, 'code' => 'regrade'], $this->json($client));

        $this->put($client, 'derivation', $fixed, $token, regrade: true);
        self::assertResponseIsSuccessful();
    }

    public function testLayoutIsLockedButNotTheScoring(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation');
        $crawler = $client->request('GET', '/epreuves/derivation/mise-en-page');
        self::assertSelectorExists('#layout_form_idDigits[disabled]');

        // Un champ désactivé ignore ce qui est envoyé, même en forçant la requête
        $form = $crawler->selectButton('Enregistrer les réglages')->form();
        $values = $form->getPhpValues();
        $values['layout_form']['idDigits'] = '10';
        $values['layout_form']['singleWrongPenalty'] = '0.5';
        $client->request('POST', '/epreuves/derivation/mise-en-page', $values);
        self::assertResponseRedirects('/epreuves/derivation/mise-en-page', 303);

        $exam = $this->exam($teacher, 'derivation');
        self::assertSame(8, $exam->getSettings()->idDigits);
        self::assertSame(0.5, $exam->getScoring()->singleWrongPenalty);
        self::assertNotNull($exam->getCopiesGeneratedAt(), 'Changer le barème ne retire pas les copies.');
    }

    public function testWithScansAScoringChangeAsksForConfirmation(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation', withScan: true);
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', ['layout_form[singleWrongPenalty]' => '0.5']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#layout_form_regrade_error1', 'Confirmez');
        self::assertSame(0.0, $this->exam($teacher, 'derivation')->getScoring()->singleWrongPenalty);

        $client->submitForm('Enregistrer les réglages', ['layout_form[singleWrongPenalty]' => '0.5', 'layout_form[regrade]' => true]);
        self::assertResponseRedirects('/epreuves/derivation/mise-en-page', 303);
        self::assertSame(0.5, $this->exam($teacher, 'derivation')->getScoring()->singleWrongPenalty);

        // Rien changé au barème : pas de confirmation
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages');
        self::assertResponseRedirects('/epreuves/derivation/mise-en-page', 303);
    }

    public function testImportIsRefused(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation');
        $before = $this->subject($teacher);
        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', [
            'import_form[source]' => "# Question importée {unique}\n+ oui\n- non\n",
            'import_form[format]' => 'tickly',
            'import_form[placement]' => 'replace',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'sont verrouillés');
        self::assertSame($before, $this->subject($teacher));
    }

    public function testUnlockWithdrawsTheCopiesButKeepsTheSeed(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $seed = $this->generate($teacher, 'derivation');
        $crawler = $client->request('GET', '/epreuves/derivation/questions');

        // Sans la case « J'ai compris » : rien ne se passe
        $form = $crawler->selectButton('Déverrouiller et retirer les copies')->form();
        $client->request('POST', $form->getUri(), ['_token' => $form->get('_token')->getValue()]);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Cochez « J\'ai compris »');
        self::assertNotNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());

        $client->submit($client->getCrawler()->selectButton('Déverrouiller et retirer les copies')->form(['understood' => '1']));
        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Sujet déverrouillé');
        self::assertSelectorNotExists('.lock-notice');

        $exam = $this->exam($teacher, 'derivation');
        self::assertNull($exam->getCopiesGeneratedAt());
        self::assertSame($seed, $exam->getShuffleSeed(), 'La graine est conservée.');
    }

    public function testUnlockIsRefusedWhileScansDependOnTheCopies(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation', withScan: true);
        $client->request('GET', '/epreuves/derivation/questions');
        $token = (string) $client->getCrawler()->filter('.lock-notice form input[name="_token"]')->attr('value');
        self::assertNotSame('', $token);

        // Pas de formulaire de déverrouillage ; une requête forcée ne retire rien
        self::assertSelectorNotExists('.lock-notice__unlock');
        $client->request('POST', '/epreuves/derivation/deverrouiller', ['_token' => $token, 'understood' => '1']);
        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        self::assertNotNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
    }

    public function testDuplicatingGivesAnUnlockedVersion(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $this->generate($teacher, 'derivation', withScan: true);
        $client->request('GET', '/epreuves/derivation/questions');
        $client->submitForm('Dupliquer pour une nouvelle version');
        self::assertResponseRedirects();
        $client->followRedirect();

        $slug = (string) preg_replace('#^/epreuves/([^/]+)/.*$#', '$1', (string) $client->getRequest()->getPathInfo());
        self::assertNotSame('derivation', $slug);
        self::assertNull($this->exam($teacher, $slug)->getCopiesGeneratedAt());
    }

    /** Copies générées, avec ou sans scans (l'épreuve d'exemple en a), sans passer par Typst ; renvoie la graine. */
    private function generate(User $teacher, string $slug, bool $withScan = false): int
    {
        $exam = $this->exam($teacher, $slug);
        $exam->markCopiesGenerated();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $files = static::getContainer()->get(ScanFileRepository::class)->findByExam($exam);
        if ($withScan && [] === $files) {
            $entityManager->persist(new ScanFile($exam, 'copieur.pdf', 'test.pdf'));
        }
        if (!$withScan) {
            array_map($entityManager->remove(...), $files);
        }
        $entityManager->flush();

        return $exam->getShuffleSeed();
    }

    /** @return array{0: list<array<string, mixed>>, 1: string} sujet et jeton de l'éditeur */
    private function editor(KernelBrowser $client, string $slug): array
    {
        $client->request('GET', '/epreuves/'.$slug.'/questions');
        $json = $client->getCrawler()->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value');
        /** @var array{subject: list<array<string, mixed>>, csrfToken: string} $props */
        $props = json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);

        return [$props['subject'], $props['csrfToken']];
    }

    /** @param list<array<string, mixed>> $items */
    private function put(KernelBrowser $client, string $slug, array $items, string $token, bool $regrade = false): void
    {
        $client->request('PUT', '/epreuves/'.$slug.'/sujet', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: json_encode(['items' => $items] + ($regrade ? ['regrade' => true] : []), \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function json(KernelBrowser $client): array
    {
        /* @var array<string, mixed> */
        return json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @param list<array<string, mixed>> $items */
    private function firstQuestion(array $items): int
    {
        foreach ($items as $i => $item) {
            if ('q' === $item['k'] && 'o' !== ($item['ty'] ?? null)) {
                return $i;
            }
        }
        self::fail('Aucune question à cocher.');
    }

    private function subject(User $teacher): string
    {
        return (string) json_encode(array_map(static fn ($q): string => $q->getStatement(), $this->exam($teacher, 'derivation')->getQuestions()));
    }

    private function exam(User $teacher, string $slug): Exam
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, $slug);
        self::assertInstanceOf(Exam::class, $exam);

        return $exam;
    }
}
