<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\Section;
use App\Entity\User;
use App\Exam\AnswerSheet;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ImportTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const FIXTURE = __DIR__.'/../Fixtures/import/amc-sans-en-tete.txt';
    private const GIFT = "::Q1:: Unité de la pression ? {=Pa ~J ~W}\n\nCapitale de l'Italie ? {=Rome}\n";

    public function testPastedGiftIsAppendedAndWarningsAreShown(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', ['import_form[source]' => self::GIFT]);

        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', '2 questions importées.');
        self::assertSelectorTextContains('main', 'reprises en réponse rédigée');

        $questions = $this->exam($teacher, 'derivation')->getQuestions();
        self::assertCount(8, $questions, '6 questions d\'exemple + 2 importées');
        self::assertSame('Unité de la pression ?', $questions[6]->getStatement());
    }

    public function testUploadedAmcFileReplacesTheSubject(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $path = tempnam(sys_get_temp_dir(), 'amc');
        file_put_contents($path, "Title: Test\n\n*( Partie 1\n* Question A ?\n+ oui\n- non\n*)\n");

        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', [
            'import_form[file]' => new UploadedFile($path, 'sujet.txt', 'text/plain', test: true),
            'import_form[format]' => 'amc-txt',
            'import_form[placement]' => 'replace',
        ]);

        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        $exam = $this->exam($teacher, 'derivation');
        self::assertCount(2, $exam->getItems());
        self::assertSame('Question A ?', $exam->getQuestions()[0]->getStatement());
    }

    public function testIncompatibleQuestionsAreListedWithTheirLine(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $path = tempnam(sys_get_temp_dir(), 'amc');
        // Marque d'ordre des octets et fins de ligne Windows, comme un fichier enregistré par le Bloc-notes
        // Une question à 27 réponses ajoutée au fichier (ligne 55) : au-delà de A à Z
        $text = file_get_contents(self::FIXTURE)."\n** Trop de choix ?\n".str_repeat("- choix\n", 26)."+ le bon\n";
        file_put_contents($path, "\xEF\xBB\xBF".str_replace("\n", "\r\n", $text));

        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', ['import_form[file]' => new UploadedFile($path, 'source.txt', 'text/plain', test: true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-summary', 'Ligne 55 : Une question compte au plus 26 réponses, de A à Z (27 ici).');
        self::assertSelectorTextContains('#import_form_file_error1', 'Ligne 55');
        self::assertSelectorTextContains('main', 'Rien n\'a été importé.');
        $link = $client->getCrawler()->selectLink('Télécharger le texte annoté');
        self::assertSame('sujet-annote.txt', $link->attr('download'));
        $annotated = rawurldecode(substr((string) $link->attr('href'), \strlen('data:text/plain;charset=utf-8,')));
        self::assertStringContainsString("# Tickly, erreur : une question compte au plus 26 réponses, de A à Z (27 ici). Retirez des réponses ou partagez la question en deux.\n** Trop de choix ?", $annotated);
        self::assertStringContainsString("# Tickly, remarque : la réponse « SCOOP » est écrite deux fois dans la même question.\n- SCOOP", $annotated);
        self::assertCount(6, $this->exam($teacher, 'derivation')->getQuestions(), 'Sujet inchangé');
    }

    public function testFileWithoutHeaderIsImported(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);

        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', ['import_form[source]' => (string) file_get_contents(self::FIXTURE), 'import_form[placement]' => 'replace']);

        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', '7 questions importées.');
        self::assertSelectorTextContains('main', 'Ligne 50 : La réponse « SCOOP » est écrite deux fois');

        $exam = $this->exam($teacher, 'derivation');
        self::assertCount(7, $exam->getQuestions());
        self::assertSame('Qu\'est-ce qu\'une personne morale ?', $exam->getQuestions()[0]->getStatement());
        self::assertTrue($exam->getQuestions()[4]->isGrouped(), 'Question du cas pratique rattachée à son texte');
        self::assertCount(12, $exam->getQuestions()[6]->getAnswers(), 'Plus de 10 réponses');
    }

    /** Partiel AMC-TXT écrit en LaTeX : mise en forme, ordre et réponses dans le sujet repris (retour d'un enseignant). */
    public function testLatexAmcFileKeepsStyleOrderAndAnswerSheet(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', [
            'import_form[source]' => (string) file_get_contents(__DIR__.'/../Fixtures/import/amc-latex-style.txt'),
            'import_form[placement]' => 'replace',
        ]);

        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('main', 'Réglages du fichier AMC repris : feuille réponse « Réponses dans le sujet », questions mélangées, sauf dans 2 sections, numéro d\'élève à 8 chiffres, réponses dans l\'ordre pour 1 question.');
        self::assertSelectorTextContains('main', '2 traits (\\rule) non repris');

        $exam = $this->exam($teacher, 'derivation');
        self::assertSame(AnswerSheet::Inline, $exam->getSettings()->answerSheet);
        self::assertTrue($exam->getSettings()->shuffleQuestions);
        self::assertSame(8, $exam->getSettings()->idDigits);
        $questions = $exam->getQuestions();
        self::assertCount(7, $questions);
        self::assertSame('Que désigne le raccourci `~` dans un chemin ?', $questions[2]->getStatement());
        self::assertTrue($questions[6]->hasAnswersInOrder());
        $sections = array_values(array_filter($exam->getItems()->toArray(), static fn ($item): bool => $item instanceof Section));
        self::assertSame([false, true, false, true], array_map(static fn (Section $s): bool => $s->hasQuestionsInOrder(), $sections));
        self::assertSame('Une seule bonne réponse par question.', $sections[2]->getIntro());

        // L'aperçu de la mise en page part des réglages enregistrés
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('&quot;separate&quot;:false', (string) $client->getResponse()->getContent());
    }

    public function testAmcScoringIsTranslatedBothWays(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', [
            'import_form[source]' => "DefaultScoringS: m=-1\n\n*{b=2} Question A ?\n+ oui\n-{-2} non\n\n**{haut=3} Question B ?\n+ a\n- b\n+ c\n",
            'import_form[format]' => 'amc-txt',
            'import_form[placement]' => 'replace',
        ]);
        self::assertResponseRedirects('/epreuves/derivation/questions', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('main', 'Barème par défaut du fichier AMC traduit');

        $exam = $this->exam($teacher, 'derivation');
        self::assertSame('faux=-1', $exam->getScoring()->singleStrategy);
        self::assertSame('juste=2', $exam->getQuestions()[0]->getScoring());
        self::assertSame('points=-2', $exam->getQuestions()[0]->getAnswers()[1]?->getScoring());
        self::assertSame(3.0, $exam->getQuestions()[1]->getPoints());

        $client->request('GET', '/epreuves/derivation/sujet-amc.txt');
        self::assertResponseIsSuccessful();
        $text = (string) $client->getResponse()->getContent();
        self::assertStringContainsString("*{b=2,m=-1} Question A ?\n+ oui\n-{b=-2} non", $text);
        self::assertStringContainsString('**{haut=3} Question B ?', $text);
    }

    public function testEmptyImportIsRefusedAccessibly(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer');

        self::assertResponseStatusCodeSame(422);
        self::assertPageTitleContains('Erreur');
        self::assertSelectorTextContains('#import_form_file_error1', 'Choisissez un fichier ou collez le texte');
    }

    public function testTextWithoutQuestionsIsRefused(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', ['import_form[source]' => 'Bonjour à tous']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#import_form_source_error1', 'Aucune question reconnue');
    }

    public function testBinaryFileIsRefused(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $path = tempnam(sys_get_temp_dir(), 'bin');
        file_put_contents($path, "\xFF\xD8\xFF\xE0 pas du texte \xC3");

        $client->request('GET', '/epreuves/derivation/importer');
        $client->submitForm('Importer', ['import_form[file]' => new UploadedFile($path, 'photo.jpg', 'image/jpeg', test: true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#import_form_file_error1', 'pas un texte lisible');
    }

    public function testSubjectIsExportedAsTicklyText(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/sujet.txt');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertStringContainsString('attachment; filename=derivation.txt', (string) $client->getResponse()->headers->get('Content-Disposition'));
        $text = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith('## Partie A : calcul de dérivées', $text);
        self::assertStringContainsString('# Sur quels intervalles $f$ est-elle croissante ? {multiple, 2 pts}', $text);
    }

    private function exam(User $owner, string $slug): Exam
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($owner, $slug);
        self::assertInstanceOf(Exam::class, $exam);

        return $exam;
    }
}
