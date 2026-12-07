<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Exam\ExamStep;
use App\Exam\SubjectMapper;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Dupliquer une épreuve : sujet, réglages et liste repris, rien de la correction.
 */
final class ExamDuplicateTest extends WebTestCase
{
    use LoggedInClientTrait;

    public function testDuplicateKeepsTheSubjectButNotTheCorrection(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $repository = static::getContainer()->get(ExamRepository::class);
        $source = $repository->findOneByOwnerAndSlug($teacher, 'derivation') ?? throw new \LogicException('Épreuve introuvable.');
        $source->getScoring()->singleWrongPenalty = 0.5;
        $source->getSettings()->idDigits = 6;
        $repository->getEntityManager()->flush();

        $client->request('GET', '/epreuves/derivation/modifier');
        $client->submitForm('Dupliquer l\'épreuve');
        $copySlug = $this->slugFromRedirect($client->getResponse()->headers->get('Location'));
        self::assertStringStartsWith('derivation-controle-2-copie', $copySlug);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Épreuve dupliquée');

        $repository->getEntityManager()->clear();
        $source = $repository->findOneByOwnerAndSlug($teacher, 'derivation') ?? throw new \LogicException('Épreuve introuvable.');
        $copy = $repository->findOneByOwnerAndSlug($teacher, $copySlug) ?? throw new \LogicException('Copie introuvable.');

        self::assertSame($source->getTitle().' (copie)', $copy->getTitle());
        $mapper = new SubjectMapper();
        self::assertSame($mapper->toArray($source), $mapper->toArray($copy));
        self::assertSame(0.5, $copy->getScoring()->singleWrongPenalty);
        self::assertSame(6, $copy->getSettings()->idDigits);
        self::assertSame($source->getStudentList()?->getId(), $copy->getStudentList()?->getId());

        // Rien de la correction : graine propre, pas de copies, pas d'identification ; reprise à l'impression
        self::assertNotSame($source->getShuffleSeed(), $copy->getShuffleSeed(), "Graine propre : les copies d'une épreuve ne valent pas pour l'autre.");
        self::assertNull($copy->getCopiesGeneratedAt());
        self::assertSame([], $copy->getCopyAssignments());
        self::assertSame(ExamStep::Print, $copy->currentStep());

        // Indépendante : modifier la copie ne touche pas l'original
        $copy->getScoring()->singleWrongPenalty = 1.0;
        $repository->getEntityManager()->flush();
        $repository->getEntityManager()->clear();
        self::assertSame(0.5, ($repository->findOneByOwnerAndSlug($teacher, 'derivation') ?? throw new \LogicException())->getScoring()->singleWrongPenalty);
    }

    public function testInvalidTokenDuplicatesNothing(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $count = static::getContainer()->get(ExamRepository::class)->count(['owner' => $teacher]);

        $client->request('POST', '/epreuves/derivation/dupliquer', ['_token' => 'faux']);
        self::assertResponseRedirects('/epreuves/derivation/modifier', 303);
        self::assertSame($count, static::getContainer()->get(ExamRepository::class)->count(['owner' => $teacher]));
    }

    public function testAnotherTeachersExamCannotBeDuplicated(): void
    {
        $client = self::createLoggedInClient();
        $other = self::createTeacher();
        $exam = (new Exam($other, 'Secret'))->setSlug('secret');
        $repository = static::getContainer()->get(ExamRepository::class);
        $repository->getEntityManager()->persist($exam);
        $repository->getEntityManager()->flush();

        $client->request('POST', '/epreuves/secret/dupliquer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(404);
    }

    private function slugFromRedirect(?string $location): string
    {
        self::assertNotNull($location);
        self::assertSame(1, preg_match('#^/epreuves/([^/]+)/modifier$#', $location, $match));

        return $match[1];
    }
}
