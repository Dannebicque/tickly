<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\PrintJob;
use App\Entity\User;
use App\Exam\ExamImages;
use App\Exam\ExamLock;
use App\Exam\SubjectMapper;
use App\Print\AnswerKeyBuilder;
use App\Print\CopyBuilder;
use App\Print\CopyGenerator;
use App\Print\GeneratePrintDocument;
use App\Print\GeneratePrintDocumentHandler;
use App\Print\PrintJobKind;
use App\Print\PrintJobStatus;
use App\Repository\ExamRepository;
use App\Repository\PrintJobRepository;
use App\Tests\Support\LoggedInClientTrait;
use App\Typst\TypstRenderer;
use App\Usage\UsageRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Génération des copies et du corrigé en tâche de fond : état affiché et annoncé, verrou pendant
 * la génération, échec expliqué, corrigé refait quand une bonne réponse change.
 */
final class PrintJobTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testGenerationInProgressLocksTheSubjectAndHidesTheForm(): void
    {
        $client = $this->clientWithNewExam($teacher);
        $job = $this->job($teacher, PrintJobKind::Copies, 40);

        $client->request('GET', '/epreuves/neuve/impression');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.print-progress', 'Génération en attente : 40 copies.');
        self::assertSelectorNotExists('form[name="generate_copies_form"]');
        self::assertSelectorExists('turbo-frame#print-status[target="_top"]');
        self::assertSelectorExists('[data-scan-progress-target="announce"][data-pending="1"]');
        self::assertSelectorTextContains('[data-scan-progress-target="announce"]', 'Génération des copies en attente.');
        self::assertSelectorExists('[role="status"][data-scan-progress-target="status"]');

        $exam = $job->getExam();
        $lock = static::getContainer()->get(ExamLock::class);
        self::assertTrue($lock->isLocked($exam));
        self::assertTrue($lock->isGenerating($exam));
        self::assertFalse($lock->canUnlock($exam));
        // Le nombre demandé n'est pas encore celui de l'épreuve
        self::assertNotSame(40, $exam->getSettings()->copies);

        $token = $this->editorToken($client);
        self::assertSelectorTextContains('.lock-notice', 'Sujet verrouillé pendant la génération des copies.');
        $this->putSubject($client, $token, 'Autre question', true);
        self::assertResponseStatusCodeSame(409);
    }

    public function testStalledGenerationCanBeStartedAgain(): void
    {
        $client = $this->clientWithNewExam($teacher);
        $job = $this->job($teacher, PrintJobKind::Copies, 40);
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('UPDATE print_job SET updated_at = :at WHERE id = :id', ['at' => '2020-01-01 08:00:00', 'id' => $job->getId()]);
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $client->request('GET', '/epreuves/neuve/impression');

        self::assertSelectorTextContains('.alert', 'La génération des copies ne progresse plus');
        self::assertSelectorExists('form[name="generate_copies_form"]');
        self::assertSelectorExists('[data-scan-progress-target="announce"][data-pending="0"]');
        self::assertFalse(static::getContainer()->get(ExamLock::class)->isLocked($this->exam($teacher)));
    }

    public function testFailureIsExplainedAndKeepsTheCopyCount(): void
    {
        $client = $this->clientWithNewExam($teacher);
        $job = $this->job($teacher, PrintJobKind::Copies, 40);
        $container = static::getContainer();
        // Typst qui échoue
        $copies = new CopyGenerator(
            $container->get(CopyBuilder::class),
            $container->get(AnswerKeyBuilder::class),
            new TypstRenderer('/nulle/part', 'false'),
            $container->get(ExamImages::class),
            (string) $container->getParameter('app.copies_dir'),
        );
        $entityManager = $container->get(EntityManagerInterface::class);

        (new GeneratePrintDocumentHandler($entityManager, $copies, new NullLogger(), $container->get(UsageRecorder::class)))(new GeneratePrintDocument((int) $job->getId()));

        $job = $container->get(PrintJobRepository::class)->findFor($this->exam($teacher), PrintJobKind::Copies);
        self::assertNotNull($job);
        self::assertSame(PrintJobStatus::Failed, $job->getStatus());
        $exam = $this->exam($teacher);
        self::assertNull($exam->getCopiesGeneratedAt());
        self::assertNotSame(40, $exam->getSettings()->copies);
        self::assertFalse($container->get(ExamLock::class)->isLocked($exam));

        $client->request('GET', '/epreuves/neuve/impression');
        self::assertSelectorTextContains('.alert', 'La génération des copies a échoué.');
        self::assertSelectorTextContains('.alert', 'Vérifiez les formules et les images du sujet');
        self::assertSelectorExists('form[name="generate_copies_form"]');
        self::assertSelectorTextContains('[data-scan-progress-target="announce"]', 'a échoué');
    }

    public function testAnswerKeyFollowsAChangedCorrectAnswer(): void
    {
        $client = $this->clientWithNewExam($teacher);
        $copies = static::getContainer()->get(CopyGenerator::class);
        if (!$copies->isAvailable()) {
            self::markTestSkipped('Typst n\'est pas installé (TYPST_BIN).');
        }
        $client->request('GET', '/epreuves/neuve/impression');
        $client->submitForm('Générer les copies', ['generate_copies_form[copies]' => '2']);
        $client->followRedirect();
        $exam = $this->exam($teacher);
        self::assertSame(2, $exam->getSettings()->copies);
        $answerKey = $copies->storedAnswerKey($exam);
        self::assertNotNull($answerKey);
        self::assertNull(static::getContainer()->get(PrintJobRepository::class)->findFor($exam, PrintJobKind::AnswerKey));
        $before = (string) file_get_contents($answerKey.'.sha1');

        // Bonne réponse changée après la génération (permis par le verrou)
        $this->putSubject($client, $this->editorToken($client), 'Question', false);
        self::assertResponseIsSuccessful();
        self::assertNull($copies->storedAnswerKey($this->exam($teacher)));

        // La page Impression le prépare à nouveau (aussitôt ici : transport synchrone)
        $client->request('GET', '/epreuves/neuve/impression');
        self::assertSelectorExists('a[href="/epreuves/neuve/impression/corrige.pdf"]');
        self::assertNotSame($before, (string) file_get_contents($answerKey.'.sha1'));
        $client->request('GET', '/epreuves/neuve/impression/corrige.pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF', (string) file_get_contents($answerKey));
    }

    private function editorToken(KernelBrowser $client): string
    {
        $client->request('GET', '/epreuves/neuve/questions');
        $json = $client->getCrawler()->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value');
        /** @var array{csrfToken: string} $props */
        $props = json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);

        return $props['csrfToken'];
    }

    /** Sujet d'une question à deux réponses, « Oui » juste ou non. */
    private function putSubject(KernelBrowser $client, string $token, string $statement, bool $yesIsRight): void
    {
        $client->request('PUT', '/epreuves/neuve/sujet', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], content: json_encode(['items' => [
            ['k' => 'q', 'e' => $statement, 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => [['t' => 'Oui', 'ok' => $yesIsRight], ['t' => 'Non', 'ok' => !$yesIsRight]]],
        ]], \JSON_THROW_ON_ERROR));
    }

    /** @param-out User $teacher */
    private function clientWithNewExam(?User &$teacher = null): KernelBrowser
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $exam = (new Exam($teacher, 'Neuve'))->setSlug('neuve');
        (new SubjectMapper())->replace($exam, [['k' => 'q', 'e' => 'Question', 'ty' => 'u', 'p' => 1, 'g' => false, 'a' => [['t' => 'Oui', 'ok' => true], ['t' => 'Non', 'ok' => false]]]]);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        return $client;
    }

    /** Demande enregistrée, pas encore traitée (le worker ne tourne pas). */
    private function job(User $teacher, PrintJobKind $kind, ?int $copies = null): PrintJob
    {
        $job = new PrintJob($this->exam($teacher), $kind);
        $job->queue($copies);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($job);
        $entityManager->flush();

        return $job;
    }

    private function exam(User $owner): Exam
    {
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, 'neuve');
        self::assertInstanceOf(Exam::class, $exam);
        static::getContainer()->get(EntityManagerInterface::class)->refresh($exam);

        return $exam;
    }
}
