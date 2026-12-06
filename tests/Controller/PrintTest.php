<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Print\CopyGenerator;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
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
        self::assertSelectorTextContains('table', '30 copies');
        self::assertSelectorNotExists('.alert--info:contains("données d\'exemple")');
    }

    public function testEmptySubjectCannotBeGenerated(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/thermo/impression');

        self::assertSelectorTextContains('.alert', 'aucune question');
        self::assertSelectorNotExists('form[action$="/impression"] button');
        $client->request('GET', '/epreuves/thermo/impression/copies.pdf');
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidTokenGeneratesNothing(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('POST', '/epreuves/derivation/impression', ['_token' => 'faux']);

        self::assertResponseRedirects('/epreuves/derivation/impression', 303);
        self::assertNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
    }

    public function testEditingTheSubjectOutdatesGeneratedCopies(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $exam = $this->exam($teacher, 'derivation');
        $seed = $exam->getShuffleSeed();
        $exam->markCopiesGenerated();
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages');

        $exam = $this->exam($teacher, 'derivation');
        self::assertNull($exam->getCopiesGeneratedAt());
        self::assertSame($seed, $exam->getShuffleSeed(), 'La graine est conservée.');
    }

    public function testGenerateDownloadAndOutdate(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        if (!static::getContainer()->get(CopyGenerator::class)->isAvailable()) {
            self::markTestSkipped('Typst n\'est pas installé (TYPST_BIN).');
        }
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages', ['layout_form[copies]' => '3']);

        $client->request('GET', '/epreuves/derivation/impression');
        $client->submitForm('Générer les 3 copies');
        self::assertResponseRedirects('/epreuves/derivation/impression', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('.alert--ok', 'Copies prêtes');

        $client->request('GET', '/epreuves/derivation/impression/copies.pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('attachment; filename=copies-derivation.pdf', (string) $client->getResponse()->headers->get('Content-Disposition'));

        $client->request('GET', '/epreuves/derivation/impression/copie-exemple.pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF', (string) $client->getResponse()->getContent());

        // Un changement de mise en page rend les copies obsolètes
        $client->request('GET', '/epreuves/derivation/mise-en-page');
        $client->submitForm('Enregistrer les réglages');
        $client->request('GET', '/epreuves/derivation/impression/copies.pdf');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/epreuves/derivation/impression');
        self::assertAnySelectorTextContains('.alert', 'ne sont plus à jour');
        self::assertNull($this->exam($teacher, 'derivation')->getCopiesGeneratedAt());
    }

    public function testAnotherTeachersCopiesAreNotFound(): void
    {
        $client = self::createLoggedInClient();
        $other = self::createTeacher();
        $exam = (new Exam($other, 'Secret'))->setSlug('secret');
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        foreach (['impression', 'impression/copies.pdf', 'impression/copie-exemple.pdf'] as $page) {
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
