<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\Section;
use App\Entity\User;
use App\Exam\ExamStep;
use App\Exam\FinalGrade;
use App\Exam\MarkRounding;
use App\Exam\MultipleChoiceRule;
use App\Exam\PaperTemplate;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Création, enregistrement du sujet, réglages et suppression d'une épreuve.
 */
final class ExamControllerTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testNewTeacherSeesAnEmptyState(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/epreuves');

        self::assertSelectorTextContains('.empty h2', 'Aucune épreuve');
        self::assertSelectorExists('.empty a[href="/epreuves/nouvelle"]');
    }

    public function testCardsShowWhatIsWaiting(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $crawler = $client->request('GET', '/epreuves');
        $card = static function (string $title) use (&$crawler): string {
            return $crawler->filter('.card')->reduce(static fn ($c): bool => $c->filter('h2')->text() === $title)->text();
        };

        self::assertStringContainsString('4 points à vérifier Vérifier 4 points', $card('Dérivation, contrôle 2'));
        self::assertStringContainsString('Brouillon Écrire les questions', $card('Thermodynamique, évaluation diagnostique'));
        self::assertStringContainsString('Terminée Voir les notes', $card('La guerre froide, QCM de révision'));

        // Vérification terminée : restent les copies à identifier (conflit, numéro incomplet)
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'derivation');
        self::assertNotNull($exam);
        $exam->completeStep(ExamStep::Verification);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $crawler = $client->request('GET', '/epreuves');
        self::assertMatchesRegularExpression('/\\d+ copies à identifier/', $card('Dérivation, contrôle 2'));
    }

    public function testCreateExamOpensTheChosenEditorTab(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $client->request('GET', '/epreuves/nouvelle');
        $client->submitForm('Créer et écrire les questions', [
            'exam_form[title]' => 'Probabilités, contrôle 3',
            'exam_form[examDate]' => '2026-12-18',
            'exam_form[editorMode]' => 'text',
        ]);

        self::assertResponseRedirects('/epreuves/probabilites-controle-3/questions?mode=text', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Probabilités, contrôle 3');
        self::assertSame('text', $this->editorProps($client)['initialMode']);

        $exam = $this->exam($teacher, 'probabilites-controle-3');
        self::assertSame('2026-12-18', $exam->getExamDate()?->format('Y-m-d'));
        self::assertSame([], $exam->getQuestions());
    }

    public function testNewExamFromAnExistingFileOpensTheCheckedImport(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $client->request('GET', '/epreuves/nouvelle');
        $client->submitForm('Créer et écrire les questions', [
            'exam_form[title]' => 'Géographie',
            'exam_form[subjectFile]' => new UploadedFile(__DIR__.'/../Fixtures/import/amc-latex.tex', 'controle.tex', 'text/x-tex', test: true),
        ]);

        self::assertResponseRedirects('/epreuves/geographie/importer', 303);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="status"]', 'Vérifiez les questions lues dans votre fichier');
        self::assertSelectorTextContains('#import-check-title', '4 questions reconnues');
        self::assertSame('replace', $client->getCrawler()->filter('input[name="import_form[placement]"][checked]')->attr('value'));
        self::assertSame([], $this->exam($teacher, 'geographie')->getQuestions(), 'Rien d\'enregistré avant « Importer »');

        $client->submitForm('Importer les 4 questions');
        self::assertResponseRedirects('/epreuves/geographie/questions', 303);
        self::assertCount(4, $this->exam($teacher, 'geographie')->getQuestions());

        // Le fichier n'est vérifié qu'une fois : l'écran d'import revient à son état de départ
        $client->request('GET', '/epreuves/geographie/importer');
        self::assertSelectorNotExists('.import-check');
    }

    public function testNewExamWithAnUnreadableFileIsNotCreated(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $path = tempnam(sys_get_temp_dir(), 'bin');
        file_put_contents($path, "\xFF\xD8\xFF\xE0 pas du texte \xC3");
        $client->request('GET', '/epreuves/nouvelle');
        $client->submitForm('Créer et écrire les questions', [
            'exam_form[title]' => 'Géographie',
            'exam_form[subjectFile]' => new UploadedFile($path, 'photo.jpg', 'image/jpeg', test: true),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#exam_form_subjectFile_error1', 'pas un texte lisible');
        self::assertSelectorExists('[role="alert"] a[href="#exam_form_subjectFile"]');
        self::assertNull(static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'geographie'));
    }

    public function testNewExamWithoutTitleShowsAccessibleError(): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', '/epreuves/nouvelle');
        $client->submitForm('Créer et écrire les questions', ['exam_form[title]' => '  ']);

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorExists('input#exam_form_title[aria-invalid="true"]');
        self::assertSelectorTextContains('#exam_form_title_error1', 'Indiquez un titre');
        self::assertSelectorExists('[role="alert"] a[href="#exam_form_title"]');
    }

    public function testAnotherTeachersExamIsNotFound(): void
    {
        $client = self::createLoggedInClient();
        $other = self::createTeacher();
        $this->persistExam($other, 'secret');

        foreach (['questions', 'mise-en-page', 'notes', 'modifier', 'supprimer'] as $page) {
            $client->request('GET', '/epreuves/secret/'.$page);
            self::assertResponseStatusCodeSame(404, $page);
        }
        $this->putSubject($client, 'secret', [], 'jeton');
        self::assertResponseStatusCodeSame(404);
    }

    public function testEditorSavesTheSubject(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'derivee');
        $token = $this->editorToken($client, 'derivee');

        $this->putSubject($client, 'derivee', [
            ['k' => 'sec', 't' => 'Partie A'],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Dérivée de $x^2$ ?', 'g' => false, 'a' => [['t' => '$2x$', 'ok' => true], ['t' => '$x$', 'ok' => false]]],
            ['k' => 'q', 'ty' => 'o', 'p' => 2.5, 'e' => 'Justifiez.', 'g' => false, 'a' => [], 'l' => 4],
        ], $token);

        self::assertResponseIsSuccessful();
        $saved = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame([2, 3.5], [$saved['questions'], $saved['totalPoints']]);

        $exam = $this->exam($teacher, 'derivee');
        self::assertCount(3, $exam->getItems());
        self::assertSame(1, $exam->getStepsDone(), 'L\'étape Questions est terminée.');

        // Le sujet enregistré revient dans l'éditeur au chargement suivant
        $client->request('GET', '/epreuves/derivee/questions');
        self::assertSame('Dérivée de $x^2$ ?', $this->editorProps($client)['subject'][1]['e']);
        self::assertSame($saved['version'], $this->editorProps($client)['version'], 'La version ne dépend pas de l\'aller-retour en base.');
        self::assertSelectorExists('meta[name="turbo-cache-control"][content="no-cache"]');
    }

    public function testASubjectChangedInAnotherTabIsNotOverwritten(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'onglets');
        $client->request('GET', '/epreuves/onglets/questions');
        ['csrfToken' => $token, 'version' => $opened] = $this->editorProps($client);

        // Premier onglet
        $this->putSubject($client, 'onglets', [['k' => 'sec', 't' => 'Premier onglet']], $token, $opened);
        self::assertResponseIsSuccessful();
        $first = json_decode((string) $client->getResponse()->getContent(), true)['version'];

        // Second onglet, ouvert avant : refusé, rien n'est écrasé
        $second = [['k' => 'sec', 't' => 'Second onglet']];
        $this->putSubject($client, 'onglets', $second, $token, $opened);
        self::assertResponseStatusCodeSame(409);
        $refusal = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame(['stale', $first], [$refusal['code'], $refusal['version']]);
        self::assertSame('Premier onglet', $this->sectionTitle($teacher, 'onglets'));

        // Même contenu que la version enregistrée : pas de conflit
        $this->putSubject($client, 'onglets', [['k' => 'sec', 't' => 'Premier onglet']], $token, $opened);
        self::assertResponseIsSuccessful();

        // « Remplacer par ma version » : la modification porte sur la version signalée
        $this->putSubject($client, 'onglets', $second, $token, $refusal['version']);
        self::assertResponseIsSuccessful();
        self::assertSame('Second onglet', $this->sectionTitle($teacher, 'onglets'));
    }

    public function testEditorSaveIsRefusedWithoutAValidToken(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'jeton');

        $this->putSubject($client, 'jeton', [['k' => 'sec', 't' => 'A']], 'faux');

        self::assertResponseStatusCodeSame(403);
        self::assertStringContainsString('session a expiré', json_decode((string) $client->getResponse()->getContent(), true)['error']);
        self::assertCount(0, $this->exam($teacher, 'jeton')->getItems());
    }

    public function testInvalidSubjectIsRefusedWithAReadableMessage(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'invalide');
        $token = $this->editorToken($client, 'invalide');

        $this->putSubject($client, 'invalide', [['k' => 'q', 'ty' => 'z']], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['error' => 'Élément 1 : type de question inconnu.'], json_decode((string) $client->getResponse()->getContent(), true));
    }

    public function testLayoutSettingsAreSaved(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/thermo/mise-en-page');
        $client->submitForm('Enregistrer les réglages', [
            'layout_form[shuffleQuestions]' => false,
            'layout_form[copies]' => '40',
            'layout_form[template]' => 'big',
            'layout_form[multipleRule]' => 'all-or-nothing',
            'layout_form[singleWrongPenalty]' => '0.25',
            'layout_form[finalGrade]' => 'raw',
        ]);

        self::assertResponseRedirects('/epreuves/thermo/mise-en-page', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Réglages enregistrés');
        self::assertCheckboxNotChecked('layout_form[shuffleQuestions]');

        $exam = $this->exam($teacher, 'thermo');
        self::assertFalse($exam->getSettings()->shuffleQuestions);
        self::assertSame(40, $exam->getSettings()->copies);
        self::assertSame(PaperTemplate::Large, $exam->getSettings()->template);
        self::assertSame(MultipleChoiceRule::AllOrNothing, $exam->getScoring()->multipleRule);
        self::assertSame(0.25, $exam->getScoring()->singleWrongPenalty);
        self::assertSame(FinalGrade::RawPoints, $exam->getScoring()->finalGrade);
        self::assertSame(0, $exam->getStepsDone(), 'Sans question, la mise en page ne fait pas avancer l\'épreuve.');
    }

    public function testDetailedStrategiesAreSavedAndChecked(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        self::assertSelectorTextContains('#scoring-preview', 'Première question de ce type du sujet');

        $client->submitForm('Enregistrer les réglages', ['layout_form[singleStrategy]' => 'bb=2']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-error', 'Réglage inconnu : « bb »');

        $client->submitForm('Enregistrer les réglages', ['layout_form[singleStrategy]' => 'juste=2, faux=-1', 'layout_form[multipleStrategy]' => 'retrait=3']);
        self::assertResponseRedirects('/epreuves/derivation/mise-en-page', 303);
        $client->followRedirect();
        // Les questions à une réponse valent désormais 2 points au lieu de 1 : l'aperçu le signale
        self::assertSelectorTextContains('#scoring-preview', 'Question 1 : 2 points d\'après son barème, 1 point dans le sujet.');

        $exam = $this->exam($teacher, 'derivation');
        self::assertSame('juste=2, faux=-1', $exam->getScoring()->singleStrategy);
        self::assertSame('retrait=3', $exam->getScoring()->multipleStrategy);
    }

    public function testDetailedFinalMarkIsSaved(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', [
            'layout_form[finalGrade]' => 'amc',
            'layout_form[markMax]' => '10',
            'layout_form[markStep]' => '0,5',
            'layout_form[markRounding]' => 's',
            'layout_form[markFloor]' => '',
            'layout_form[markSufficient]' => '8',
            'layout_form[markAllowEmpty]' => '1',
        ]);
        self::assertResponseRedirects('/epreuves/derivation/mise-en-page', 303);

        $scoring = $this->exam($teacher, 'derivation')->getScoring();
        self::assertSame(FinalGrade::Detailed, $scoring->finalGrade);
        self::assertSame(10.0, $scoring->markMax);
        self::assertSame(0.5, $scoring->markStep);
        self::assertSame(MarkRounding::Up, $scoring->markRounding);
        self::assertNull($scoring->markFloor);
        self::assertSame(8.0, $scoring->markSufficient);
        self::assertSame(1, $scoring->markAllowEmpty);

        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', ['layout_form[markStep]' => 'beaucoup']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-error', 'Indiquez un nombre');
    }

    public function testScoringPreviewUsesUnsavedSettings(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $crawler = $client->request('GET', '/epreuves/derivation/bareme/apercu', ['regle' => 'all-or-nothing', 'penalite' => '0.5', 'unique' => '', 'plusieurs' => '']);

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('turbo-frame#scoring-preview table')->eq(0)->filter('tbody tr');
        self::assertStringContainsString('Une mauvaise réponse', $rows->eq(1)->text());
        self::assertStringEndsWith('-0,5', trim($rows->eq(1)->filter('td.num')->text()));
        // Tout ou rien : une bonne réponse oubliée ne rapporte rien
        $multiple = $crawler->filter('turbo-frame#scoring-preview table')->eq(1)->filter('tbody tr');
        self::assertSame('0', trim($multiple->eq(1)->filter('td.num')->text()));

        $client->request('GET', '/epreuves/derivation/bareme/apercu', ['plusieurs' => 'formule=max(0']);
        self::assertSelectorTextContains('#scoring-preview .alert', 'Expression illisible pour « formule »');
    }

    public function testQuestionScoringPreview(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $question = ['ty' => 'm', 'p' => 2, 's' => 'juste=1, faux=-1', 'a' => [['ok' => true, 's' => ''], ['ok' => false, 's' => ''], ['ok' => true, 's' => 'juste=2']], 'ss' => '', 'sm' => 'toutourien=1'];
        $client->request('GET', '/epreuves/derivation/bareme/apercu-question', ['q' => json_encode($question)]);

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($data);
        // juste/faux (question) remplacent le tout ou rien de la section ; la case C compte double : 1 + 1 + 2 = 4
        self::assertSame(4, $data['preview']['max'] ?? null);
        self::assertSame(['4 points d\'après son barème, 2 points dans le sujet.'], $data['problems']);

        $client->request('GET', '/epreuves/derivation/bareme/apercu-question', ['q' => json_encode(['ty' => 'u', 'p' => 1, 's' => 'zz=1', 'a' => []])]);
        self::assertSame(['preview' => null, 'problems' => ['Réglage inconnu : « zz ».']], json_decode((string) $client->getResponse()->getContent(), true), 'Question sans bonne réponse : pas d\'aperçu, mais le barème est vérifié.');

        $client->request('GET', '/epreuves/derivation/bareme/apercu-question', ['q' => 'pas du JSON']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testInvalidCopiesCountIsReported(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', ['layout_form[copies]' => '0']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#layout_form_copies_error1', 'entre 1 et 2000');
    }

    public function testExamCanBeRenamedThenDeleted(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'a-renommer');

        $client->request('GET', '/epreuves/a-renommer/modifier');
        $client->submitForm('Enregistrer', ['exam_form[title]' => 'Nouveau titre']);
        self::assertResponseRedirects('/epreuves/a-renommer/questions', 303);
        self::assertSame('Nouveau titre', $this->exam($teacher, 'a-renommer')->getTitle());

        $client->request('GET', '/epreuves/a-renommer/supprimer');
        self::assertSelectorTextContains('h1', 'Supprimer « Nouveau titre » ?');
        self::assertSelectorTextContains('.card--danger', 'le sujet (0 question)');
        self::assertSelectorTextContains('#delete_exam_form_title_help', 'Recopiez « Nouveau titre » pour confirmer.');

        // Nom oublié ou différent : rien n'est effacé, l'erreur mène au champ
        $client->submitForm('Supprimer définitivement l\'épreuve', ['delete_exam_form[title]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[role="alert"] a[href="#delete_exam_form_title"]');
        $client->submitForm('Supprimer définitivement l\'épreuve', ['delete_exam_form[title]' => 'Autre titre']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#delete_exam_form_title_error1', 'ne correspond pas');
        self::assertNotNull(static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'a-renommer'));

        // Casse et espaces en trop ne comptent pas
        $client->submitForm('Supprimer définitivement l\'épreuve', ['delete_exam_form[title]' => '  nouveau   TITRE ']);
        self::assertResponseRedirects('/epreuves', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Épreuve « Nouveau titre » supprimée');
        self::assertNull(static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'a-renommer'));
    }

    public function testOnlyTheOwnerCanDeleteAnExam(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'a-garder');

        $client->loginUser(self::createTeacher('M. Martin'));
        $client->request('GET', '/epreuves/a-garder/supprimer');
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', '/epreuves/a-garder/supprimer', ['delete_exam_form' => ['title' => 'Épreuve a-garder', '_token' => 'x']]);
        self::assertResponseStatusCodeSame(404);
        self::assertNotNull(static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'a-garder'));
    }

    public function testDeletionNeedsAValidToken(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'a-proteger');

        $client->request('POST', '/epreuves/a-proteger/supprimer', ['delete_exam_form' => ['title' => 'Épreuve a-proteger', '_token' => 'jeton-invalide']]);
        self::assertResponseStatusCodeSame(422);
        self::assertAnySelectorTextContains('[role="alert"]', 'La demande a expiré');
        self::assertNotNull(static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'a-proteger'));
    }

    public function testDangerZoneLeadsToTheConfirmation(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $this->persistExam($teacher, 'zone');

        $crawler = $client->request('GET', '/epreuves/zone/modifier');
        self::assertSelectorTextContains('section.card--danger h2', 'Zone de danger');
        $client->click($crawler->selectLink('Supprimer l\'épreuve…')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Supprimer « Épreuve zone » ?');
    }

    private function persistExam(User $owner, string $slug): Exam
    {
        $exam = (new Exam($owner, 'Épreuve '.$slug))->setSlug($slug);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        return $exam;
    }

    private function exam(User $owner, string $slug): Exam
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, $slug);
        self::assertInstanceOf(Exam::class, $exam);

        return $exam;
    }

    private function editorToken(KernelBrowser $client, string $slug): string
    {
        $client->request('GET', '/epreuves/'.$slug.'/questions');

        return $this->editorProps($client)['csrfToken'];
    }

    /**
     * Les propriétés passées à l'îlot Vue de l'éditeur.
     *
     * @return array{subject: list<array<string, mixed>>, version: string, initialMode: string, csrfToken: string}
     */
    private function editorProps(KernelBrowser $client): array
    {
        $json = $client->getCrawler()->filter('[data-symfony--ux-vue--vue-component-value="QuestionEditor"]')->attr('data-symfony--ux-vue--vue-props-value');

        /* @var array{subject: list<array<string, mixed>>, version: string, initialMode: string, csrfToken: string} */
        return json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @param list<array<string, mixed>> $items */
    private function putSubject(KernelBrowser $client, string $slug, array $items, string $token, ?string $version = null): void
    {
        $client->request('PUT', '/epreuves/'.$slug.'/sujet', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: json_encode(['items' => $items] + (null === $version ? [] : ['version' => $version]), \JSON_THROW_ON_ERROR));
    }

    private function sectionTitle(User $owner, string $slug): string
    {
        $section = $this->exam($owner, $slug)->getItems()->first();
        self::assertInstanceOf(Section::class, $section);

        return $section->getTitle();
    }
}
