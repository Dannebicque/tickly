<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\ExamStep;
use App\Exam\SubjectMapper;
use App\Repository\ExamRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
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
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $source = $this->exam($teacher, 'derivation');
        $source->getScoring()->singleWrongPenalty = 0.5;
        $source->getSettings()->idDigits = 6;
        $entityManager->flush();

        $client->request('GET', '/epreuves/derivation/modifier');
        $client->submitForm('Dupliquer l\'épreuve');
        $copySlug = $this->slugFromRedirect($client->getResponse()->headers->get('Location'));
        self::assertStringStartsWith('derivation-controle-2-copie', $copySlug);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Épreuve dupliquée');

        $entityManager->clear();
        $source = $this->exam($teacher, 'derivation');
        $copy = $this->exam($teacher, $copySlug);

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
        $entityManager->flush();
        $entityManager->clear();
        self::assertSame(0.5, $this->exam($teacher, 'derivation')->getScoring()->singleWrongPenalty);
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
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($exam);
        $entityManager->flush();

        $client->request('POST', '/epreuves/secret/dupliquer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(404);
    }

    private function exam(User $teacher, string $slug): Exam
    {
        $exam = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, $slug);
        self::assertNotNull($exam, $slug);

        return $exam;
    }

    private function slugFromRedirect(?string $location): string
    {
        self::assertNotNull($location);
        self::assertSame(1, preg_match('#^/epreuves/([^/]+)/modifier$#', $location, $match));

        return $match[1];
    }
}
