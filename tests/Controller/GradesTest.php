<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Exam\ExamStep;
use App\Repository\ExamRepository;
use App\Tests\Support\FakeScanReader;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class GradesTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testGradesAreComputedFromTheScans(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $crawler = $client->request('GET', '/epreuves/derivation/notes');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.alert--info');
        self::assertSelectorTextContains('main', 'Ces notes sont provisoires');
        self::assertSelectorTextContains('main', '3 copies ne sont rattachées à aucun élève');
        // 48 copies reconnues ; Gabriel Durand (conflit), Noah Petit (numéro illisible), Rose Roux et l'absent : sans note
        self::assertSelectorTextContains('.page-head .lead', '48 copies notées sur 52 élèves');
        self::assertCount(52, $crawler->filter('.grades-table tbody tr'));
        self::assertCount(4, $crawler->filter('.grades-table tbody td[colspan]'));

        // Chaque ligne : total = somme des questions, note sur 20 au quart de point
        $crawler->filter('.grades-table tbody tr')->each(static function ($row): void {
            if ($row->filter('td[colspan]')->count() > 0) {
                return;
            }
            $cells = $row->filter('td.num')->each(static fn ($td): float => (float) str_replace([',', "\u{202f}"], ['.', ''], explode(' ', trim($td->text()))[0]));
            $scores = \array_slice($cells, 1, 6);
            self::assertEqualsWithDelta(max(0, array_sum($scores)), $cells[7], 0.01);
            self::assertEqualsWithDelta(round($cells[7] / 9 * 20 * 4) / 4, $cells[8], 0.001);
        });
    }

    public function testSettledCopiesGetGrades(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/identification/copies/44');
        $client->submitForm('Enregistrer');

        $crawler = $client->request('GET', '/epreuves/derivation/notes');
        self::assertSelectorTextContains('.page-head .lead', '50 copies notées');
        $rose = $crawler->filter('.grades-table tbody tr')->reduce(static fn ($row): bool => str_contains($row->text(), 'Roux Rose'));
        self::assertSame('44 : copie annotée de Rose Roux (PDF)', $rose->filter('td.num')->first()->text());
    }

    public function testAnnotatedCopy(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        FakeScanReader::willReturn([]);
        $client->request('GET', '/epreuves/derivation/notes/copies/1.pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('attachment; filename=copie-derivation-', (string) $client->getResponse()->headers->get('Content-Disposition'));
        $pages = FakeScanReader::$annotations[0]['pages'];
        self::assertNotEmpty($pages);
        $shapes = array_column(array_merge(...array_column($pages, 'marks')), 'shape');
        self::assertNotEmpty($shapes);
        self::assertEmpty(array_diff($shapes, ['tick', 'cross', 'ring']));
        // Nom, total et note en bas de la première page ; points de chaque question dans la marge
        $footer = array_column($pages[0]['texts'], 'text');
        self::assertMatchesRegularExpression('/ · [\d,]+ \/ 20 \([\d,]+ \/ 9 points\)$/', (string) end($footer));
        $margins = array_column(array_merge(...array_column($pages, 'texts')), 'text');
        self::assertNotEmpty(preg_grep('/^[\d,]+ \/ \d+$/', $margins));

        $client->request('GET', '/epreuves/derivation/notes/copies-annotees.pdf');
        self::assertResponseIsSuccessful();
        self::assertGreaterThan(\count($pages), \count(FakeScanReader::$annotations[1]['pages']));

        $client->request('GET', '/epreuves/derivation/notes/copies/999.pdf');
        self::assertResponseStatusCodeSame(404);
    }

    public function testFinalExportFinishesTheExam(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $exam = static fn (): Exam => static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'derivation') ?? throw new \LogicException('Épreuve introuvable.');

        $client->request('GET', '/epreuves/derivation/notes.csv');
        self::assertFalse($exam()->isFinished(), 'Notes provisoires : l\'épreuve n\'est pas terminée.');

        $exam()->completeStep(ExamStep::Identification);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $client->request('GET', '/epreuves/derivation/notes.csv');
        self::assertTrue($exam()->isFinished());
    }

    public function testCsvExport(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/derivation/notes.csv');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertStringContainsString('attachment; filename=notes-derivation.csv', (string) $client->getResponse()->headers->get('Content-Disposition'));
        $content = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith("\u{FEFF}Nom;Prénom;Numéro;Copie;\"Q1 (/1)\";", $content);
        self::assertStringContainsString(';"Total (/9)";"Note (/20)"', $content);
        self::assertMatchesRegularExpression('/^Roux;Rose;22134229;;;;;;;;;"Sans copie";$/m', $content);
        self::assertStringNotContainsString(';-0', $content);
        self::assertCount(53, explode("\n", trim($content)));
    }

    /** Une page de réponses jamais reçue : l'écran et le tableur préviennent que la note est peut-être trop basse. */
    public function testIncompleteCopiesAreFlagged(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $client->request('GET', '/epreuves/derivation/notes');
        self::assertSelectorTextNotContains('main', 'copie incomplète');

        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'derivation') ?? throw new \LogicException('Épreuve introuvable.');
        $exam->markCopiesGenerated();
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        // Copie 1 : cases imprimées en pages 2 et 3 ; seule la page 2 est dans les scans d'exemple
        $layout = \sprintf('%s/%d.layout.json', static::getContainer()->getParameter('app.copies_dir'), $exam->getId());
        (new Filesystem())->dumpFile($layout, (string) json_encode([
            'copies' => [['copy' => '0001', 'page' => 1]],
            'boxes' => [['copy' => '0001', 'page' => 2], ['copy' => '0001', 'page' => 3]],
        ]));

        try {
            $crawler = $client->request('GET', '/epreuves/derivation/notes');
            self::assertSelectorTextContains('main', '1 élève a une copie incomplète');
            self::assertSelectorTextContains('main', 'copie n° 1 : page 3');
            self::assertCount(1, $crawler->filter('.grades-table .badge')->reduce(static fn ($badge): bool => 'incomplète' === trim($badge->text())));

            $client->request('GET', '/epreuves/derivation/notes.csv');
            self::assertSame(1, substr_count((string) $client->getResponse()->getContent(), 'Copie incomplète : page 3 manquante ou illisible'));
        } finally {
            (new Filesystem())->remove($layout);
        }
    }

    public function testEmptyStatesWithoutScansOrList(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $client->request('GET', '/epreuves/thermo/notes');
        self::assertSelectorTextContains('.empty h2', 'Pas encore de copies');

        $client->request('GET', '/epreuves/thermo/notes.csv');
        self::assertResponseStatusCodeSame(404);
    }
}
