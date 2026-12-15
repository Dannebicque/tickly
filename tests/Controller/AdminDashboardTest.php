<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Admin\AdminAction;
use App\Admin\UsageStats;
use App\Entity\AdminAuditEntry;
use App\Entity\UsageEvent;
use App\Repository\AdminAuditEntryRepository;
use App\Tests\Support\LoggedInClientTrait;
use App\Usage\AnonymizeOldUsage;
use App\Usage\UsageKind;
use App\Usage\UsageRecorder;
use App\Usage\UsageRetention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * Tableau de bord d'usage et santé du service : chiffres globaux, tâches en échec, place occupée.
 */
final class AdminDashboardTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testDashboardAndHealthAreClosedToTeachers(): void
    {
        $client = self::createLoggedInClient();
        foreach (['GET /admin', 'GET /admin/sante', 'POST /admin/sante/espace', 'POST /admin/sante/taches/1/relancer'] as $route) {
            [$method, $url] = explode(' ', $route);
            $client->request($method, $url);
            self::assertResponseStatusCodeSame(403, $route);
        }
    }

    public function testCreatingAndDuplicatingAnExamIsCounted(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $stats = static::getContainer()->get(UsageStats::class);
        self::assertSame(0, $stats->forUser($teacher)[UsageKind::ExamCreated->value]);

        $client->request('GET', '/epreuves/nouvelle');
        $client->submitForm('Créer et écrire les questions', [
            'exam_form[title]' => 'Suites, contrôle 2',
            'exam_form[examDate]' => '2026-12-18',
            'exam_form[editorMode]' => 'text',
        ]);
        self::assertResponseRedirects();
        $crawler = $client->request('GET', '/epreuves/derivation/modifier');
        $client->submit($crawler->filter('form[action$="/dupliquer"]')->form());

        $usage = $stats->forUser($teacher);
        self::assertSame(2, $usage[UsageKind::ExamCreated->value]);
        self::assertSame(0, $usage[UsageKind::PagesRead->value]);
    }

    public function testDashboardShowsTotalsAndMonthsWithoutContent(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $admin, superAdmin: true);
        $teacher = self::createTeacher('Mme Curie');
        $recorder = static::getContainer()->get(UsageRecorder::class);
        $recorder->record($teacher, UsageKind::PagesRead, 12);
        $recorder->record($teacher, UsageKind::CopiesGenerated, 30);
        $recorder->record($teacher, UsageKind::PagesRead, 0);

        $months = static::getContainer()->get(UsageStats::class)->monthly();
        self::assertCount(UsageStats::MONTHS, $months);
        $current = $months[array_key_last($months)];
        self::assertSame((new \DateTimeImmutable())->format('Y-m'), $current['month']->format('Y-m'));
        self::assertGreaterThanOrEqual(12, $current['usage'][UsageKind::PagesRead->value]);
        self::assertGreaterThanOrEqual(1, $current['activeUsers']);

        $crawler = $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Tableau de bord');
        self::assertCount(UsageStats::MONTHS, $crawler->filter('tbody tr'));
        self::assertSelectorExists('a[aria-current="page"][href="/admin"]');
        $html = $client->getResponse()->getContent() ?: '';
        self::assertStringNotContainsString('Dérivation', $html, 'Aucun titre d\'épreuve.');

        $crawler = $client->request('GET', '/admin/inscrits/'.$teacher->getId());
        self::assertStringContainsString('12', $crawler->filter('dt:contains("Pages de scans lues") + dd')->text());
        self::assertStringContainsString('30', $crawler->filter('dt:contains("Copies générées") + dd')->text());
    }

    public function testOldUsageForgetsTheAccount(): void
    {
        self::bootKernel();
        $teacher = self::createTeacher();
        $container = static::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $old = new UsageEvent($teacher, UsageKind::PagesRead, 4, new \DateTimeImmutable(\sprintf('-%d months -1 day', UsageRetention::MONTHS)));
        $recent = new UsageEvent($teacher, UsageKind::PagesRead, 2, new \DateTimeImmutable('-1 month'));
        $entityManager->persist($old);
        $entityManager->persist($recent);
        $entityManager->flush();

        $container->get('messenger.default_bus')->dispatch(new AnonymizeOldUsage());

        $entityManager->clear();
        self::assertNull($entityManager->find(UsageEvent::class, $old->getId())?->getUser(), 'Le compte est oublié, le total reste.');
        self::assertSame(4, $entityManager->find(UsageEvent::class, $old->getId())?->getQuantity());
        self::assertSame($teacher->getId(), $entityManager->find(UsageEvent::class, $recent->getId())?->getUser()?->getId());
    }

    public function testHealthPageShowsQueueAndStorage(): void
    {
        $client = self::createLoggedInClient(superAdmin: true);
        $crawler = $client->request('GET', '/admin/sante');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Santé du service');
        self::assertCount(3, $crawler->filter('#file-titre + p + .scroll-x tbody tr'));
        self::assertSelectorTextContains('#espace-titre + dl', 'Base de données');

        $client->submit($crawler->selectButton('Mesurer à nouveau')->form());
        self::assertResponseRedirects('/admin/sante', 303);

        $client->request('POST', '/admin/sante/espace', ['_token' => 'faux']);
        self::assertResponseRedirects('/admin/sante', 303);
    }

    public function testFailedTaskCanBeRetriedOrDiscarded(): void
    {
        $client = self::createLoggedInClient(superAdmin: true, teacher: $admin);
        $teacher = self::createTeacher();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $old = new UsageEvent($teacher, UsageKind::PagesRead, 1, new \DateTimeImmutable(\sprintf('-%d months -1 day', UsageRetention::MONTHS)));
        $entityManager->persist($old);
        $entityManager->flush();
        $retryId = $this->failTask('Service de lecture injoignable');
        $discardId = $this->failTask('Délai dépassé');

        $crawler = $client->request('GET', '/admin/sante');
        self::assertSelectorTextContains('#echecs-titre ~ .scroll-x', 'Journal d\'usage (nuit)');
        self::assertSelectorTextContains('#echecs-titre ~ .scroll-x', 'Service de lecture injoignable');
        $client->submit($crawler->filter(\sprintf('form[action="/admin/sante/taches/%s/relancer"]', $retryId))->form());
        self::assertResponseRedirects('/admin/sante', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'relancée');

        // La tâche relancée a tourné : l'usage ancien a oublié son compte
        $entityManager->clear();
        self::assertNull($entityManager->find(UsageEvent::class, $old->getId())?->getUser());

        $client->request('POST', \sprintf('/admin/sante/taches/%s/abandonner', $discardId), ['_token' => 'faux']);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Le formulaire a expiré');
        self::assertSelectorTextContains('#echecs-titre ~ .scroll-x', 'Délai dépassé');
        $crawler = $client->request('GET', '/admin/sante');
        $client->submit($crawler->filter(\sprintf('form[action="/admin/sante/taches/%s/abandonner"]', $discardId))->form());
        self::assertResponseRedirects('/admin/sante', 303);
        $client->followRedirect();
        self::assertAnySelectorTextContains('#echecs-titre ~ p', 'Aucune tâche en échec.');

        $entries = static::getContainer()->get(AdminAuditEntryRepository::class)->findBy(['actor' => $admin], ['id' => 'ASC']);
        self::assertSame([AdminAction::RetryTask, AdminAction::DiscardTask], array_map(static fn (AdminAuditEntry $e): AdminAction => $e->getAction(), $entries));
        self::assertNull($entries[0]->getTarget());
        self::assertSame('Journal d\'usage (nuit)', $entries[0]->getDetails()['tache'] ?? null);
    }

    /** Dépose une tâche dans la file des échecs, comme le worker après ses nouveaux essais. */
    private function failTask(string $error): string
    {
        $transport = static::getContainer()->get('messenger.transport.failed');
        self::assertInstanceOf(TransportInterface::class, $transport);
        self::assertInstanceOf(ListableReceiverInterface::class, $transport);
        $transport->send(new Envelope(new AnonymizeOldUsage(), [
            new ErrorDetailsStamp(\RuntimeException::class, 0, $error),
            new RedeliveryStamp(3),
        ]));
        $ids = [];
        foreach ($transport->all() as $envelope) {
            $ids[] = (string) $envelope->last(TransportMessageIdStamp::class)?->getId();
        }

        return (string) max(array_map(intval(...), $ids));
    }
}
