<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\AnswerSheet;
use App\Exam\SubjectMapper;
use App\Print\CopyBuilder;
use App\Print\CopyGenerator;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Étape Impression : génération des copies avec Typst, téléchargement, sujet figé.
 *
 * Les tests qui compilent réellement les copies demandent Typst (TYPST_BIN) :
 * ils sont ignorés sans lui. La CI les lance dans l'image Docker.
 */
final class PrintTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testSummaryOfTheRealSubject(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/impression');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', '6 questions, dont 1 rédigée');
        self::assertInputValueSame('generate_copies_form[copies]', '30');
        self::assertSelectorNotExists('.alert--info:contains("données d\'exemple")');
    }

    public function testEmptySubjectCannotBeGenerated(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/thermo/impression');

        self::assertSelectorTextContains('.alert', 'aucune question');
        self::assertSelectorNotExists('form[name="generate_copies_form"]');
        $client->request('GET', '/epreuves/thermo/impression/copies.pdf');
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidTokenGeneratesNothing(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('POST', '/epreuves/derivation/impression', ['generate_copies_form' => ['copies' => '3', '_token' => 'faux']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Le formulaire a expiré');
        self::assertNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
    }

    #[TestWith(['0', 'entre 1 et 2000'])]
    #[TestWith(['2001', 'entre 1 et 2000'])]
    #[TestWith(['', 'Indiquez le nombre de copies'])]
    #[TestWith(['trente', 'Indiquez un nombre entier'])]
    public function testCopyCountIsCheckedWithAnAccessibleError(string $value, string $message): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/impression');
        $client->submitForm('Générer les copies', ['generate_copies_form[copies]' => $value]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('input#generate_copies_form_copies[aria-invalid="true"]');
        self::assertSelectorTextContains('#generate_copies_form_copies_error1', $message);
        self::assertSelectorExists('[role="alert"] a[href="#generate_copies_form_copies"]');
        self::assertNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
    }

    public function testSavingTheLayoutKeepsGeneratedCopies(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $exam = $this->exam($teacher, 'derivation');
        $exam->markCopiesGenerated();
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        // Sujet verrouillé : la mise en page ne bouge plus, les copies restent valables
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages');

        self::assertNotNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
    }

    public function testIdGridFollowsTheDigitsSetting(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        if (!static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            self::markTestSkipped('Typst n\'est pas installé (TYPST_BIN).');
        }
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', ['layout_form[idDigits]' => '12']);
        $client->request('GET', '/epreuves/derivation/impression');
        $client->submitForm('Générer les copies', ['generate_copies_form[copies]' => '1', 'generate_copies_form[understood]' => true]);

        $layoutPath = static::getContainer()->get(CopyGenerator::class)->storedLayout($this->exam($teacher, 'derivation'));
        self::assertNotNull($layoutPath);
        $layout = json_decode((string) file_get_contents($layoutPath), true, flags: \JSON_THROW_ON_ERROR);
        $grid = array_filter($layout['boxes'], static fn (array $b): bool => 'id' === $b['kind']);
        self::assertCount(120, $grid);
        self::assertSame(11, max(array_column($grid, 'digit')));
    }

    public function testDigitsSettingIsBounded(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', ['layout_form[idDigits]' => '3']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'Le numéro d\'élève compte de 4 à 12 chiffres.');
    }

    public function testGenerateDownloadAndOutdate(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        if (!static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            self::markTestSkipped('Typst n\'est pas installé (TYPST_BIN).');
        }
        // L'épreuve d'exemple a déjà été imprimée : générer à nouveau demande une confirmation
        $client->request('GET', '/epreuves/derivation/impression');
        self::assertSelectorTextContains('.regenerate-warning', 'Générer à nouveau remplace le PDF des copies');
        $client->submitForm('Générer les copies', ['generate_copies_form[copies]' => '3']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#generate_copies_form_understood_error1', 'Cochez la case');
        self::assertSelectorExists('#generate_copies_form_understood[aria-invalid="true"][aria-describedby="generate_copies_form_understood_error1"]');
        self::assertSelectorExists('[role="alert"] a[href="#generate_copies_form_understood"]');
        self::assertNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());

        // Nombre de copies choisi librement, sans liste d'élèves
        $client->submitForm('Générer les copies', ['generate_copies_form[copies]' => '3', 'generate_copies_form[understood]' => true]);
        self::assertResponseRedirects('/epreuves/derivation/impression', 303);
        $client->followRedirect();
        self::assertAnySelectorTextContains('.alert--ok', 'Génération de 3 copies demandée');
        self::assertAnySelectorTextContains('.alert--ok', 'Copies prêtes');
        self::assertSelectorTextContains('.files', '3 copies');
        // Tâche de fond terminée (transport synchrone en test) : rien ne reste en attente, le corrigé est prêt
        self::assertSelectorExists('[data-scan-progress-target="announce"][data-pending="0"]');
        self::assertSelectorTextContains('[data-scan-progress-target="announce"]', 'Copies et corrigé prêts à télécharger.');
        self::assertSelectorExists('a[href="/epreuves/derivation/impression/corrige.pdf"]');
        self::assertSame(3, $this->exam($teacher, 'derivation')->getSettings()->copies);

        // Position des cases relevée pour la lecture des scans : 3 copies, grille d'identification comprise
        $layoutPath = static::getContainer()->get(CopyGenerator::class)->storedLayout($this->exam($teacher, 'derivation'));
        self::assertNotNull($layoutPath);
        $layout = json_decode((string) file_get_contents($layoutPath), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['0001', '0002', '0003'], array_column($layout['copies'], 'copy'));
        self::assertCount(3 * 80, array_filter($layout['boxes'], static fn (array $b): bool => 'id' === $b['kind']));
        self::assertNotEmpty(array_filter($layout['boxes'], static fn (array $b): bool => 'answer' === $b['kind'] && 1 === $b['q']));

        $client->request('GET', '/epreuves/derivation/impression/copies.pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('attachment; filename=copies-derivation.pdf', (string) $client->getResponse()->headers->get('Content-Disposition'));

        $client->request('GET', '/epreuves/derivation/impression/copie-exemple.pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF', (string) $client->getResponse()->getContent());

        // Corrigé des copies générées
        $client->request('GET', '/epreuves/derivation/impression/corrige.pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('attachment; filename=corrige-derivation.pdf', (string) $client->getResponse()->headers->get('Content-Disposition'));

        // Sujet verrouillé : enregistrer la mise en page ne retire pas les copies (déverrouillage : ExamLockTest)
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages');
        $client->request('GET', '/epreuves/derivation/impression/copies.pdf');
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
        self::assertFileExists($layoutPath);
    }

    public function testLongCopiesGetAQrCodeOnEveryPage(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        if (!static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            self::markTestSkipped('Typst n\'est pas installé (TYPST_BIN).');
        }
        // 60 questions : plus de pages que les QR codes préparés au premier essai
        $question = static fn (int $n): array => ['k' => 'q', 'e' => 'Question '.$n.' : une phrase assez longue pour occuper une ligne entière du sujet imprimé.', 'ty' => 'u', 'p' => 1, 'g' => false,
            'a' => [['t' => 'Première réponse', 'ok' => true], ['t' => 'Deuxième réponse', 'ok' => false], ['t' => 'Troisième réponse', 'ok' => false], ['t' => 'Quatrième réponse', 'ok' => false]]];
        $exam = (new Exam($teacher, 'Long'))->setSlug('long');
        (new SubjectMapper())->replace($exam, array_map($question, range(1, 60)));
        $exam->getSettings()->answerSheet = AnswerSheet::Inline;
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        $client->request('GET', '/epreuves/long/impression/copie-exemple.pdf');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(CopyBuilder::QR_PAGES, preg_match_all('#/Type\s*/Page\b#', (string) $client->getResponse()->getContent()));
    }

    public function testFirstGenerationNeedsNoConfirmation(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $exam = (new Exam($teacher, 'Neuve'))->setSlug('neuve');
        (new SubjectMapper())->replace($exam, [['k' => 'q', 'e' => 'Question', 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => [['t' => 'Oui', 'ok' => true], ['t' => 'Non', 'ok' => false]]]]);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        $client->request('GET', '/epreuves/neuve/impression');
        self::assertSelectorExists('#generate_copies_form_copies');
        self::assertSelectorNotExists('.regenerate-warning');
        self::assertSelectorNotExists('#generate_copies_form_understood');
    }

    public function testAnotherTeachersCopiesAreNotFound(): void
    {
        $client = self::createLoggedInClient();
        $other = self::createTeacher();
        $exam = (new Exam($other, 'Secret'))->setSlug('secret');
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        foreach (['impression', 'impression/copies.pdf', 'impression/copie-exemple.pdf', 'impression/corrige.pdf'] as $page) {
            $client->request('GET', '/epreuves/secret/'.$page);
            self::assertResponseStatusCodeSame(404, $page);
        }
        $client->request('POST', '/epreuves/secret/impression');
        self::assertResponseStatusCodeSame(404);
    }

    private function exam(User $owner, string $slug): Exam
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, $slug);
        self::assertInstanceOf(Exam::class, $exam);

        return $exam;
    }
}
