<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Answer;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;
use App\Entity\SubjectItem;
use App\Exam\ExamSlugger;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionType;
use App\Repository\ExamRepository;
use App\Tests\Support\TeacherTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Le modèle de données s'enregistre et se relit dans l'ordre, avec sa base PostgreSQL réelle.
 */
final class ExamPersistenceTest extends KernelTestCase
{
    use TeacherTrait;

    public function testSubjectIsStoredAndReadBackInOrder(): void
    {
        self::bootKernel();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $teacher = self::createTeacher();

        $exam = new Exam($teacher, 'Dérivation, contrôle 2');
        $exam->getScoring()->multipleRule = MultipleChoiceRule::AllOrNothing;
        self::slugger()->assign($exam);

        $exam->addItem(new Section('Partie A : calcul de dérivées'));
        $exam->addItem((new Question(QuestionType::Single, 'Quelle est la dérivée de $x^2$ ?'))
            ->addAnswer(new Answer('$2x$', true))
            ->addAnswer(new Answer('$x$')));
        $exam->addItem(new SharedText('Une fonction cubique', 'On considère $f(x)=x^3-3x+1$.'));
        $exam->addItem((new Question(QuestionType::Multiple, 'Intervalles de croissance ?', 2))
            ->setGrouped(true)
            ->addAnswer(new Answer('$]-\infty\,;-1]$', true))
            ->addAnswer(new Answer('$[-1\,;1]$'))
            ->addAnswer(new Answer('$[1\,;+\infty[$', true)));
        $exam->addItem((new Question(QuestionType::Open, 'Dressez le tableau de variations.', 3))->setGrouped(true)->setLines(6));

        $entityManager->persist($exam);
        $entityManager->flush();
        $entityManager->clear();

        $reloaded = static::getContainer()->get(ExamRepository::class)->findOneByOwnerAndSlug($teacher, 'derivation-controle-2');
        self::assertInstanceOf(Exam::class, $reloaded);
        self::assertSame(MultipleChoiceRule::AllOrNothing, $reloaded->getScoring()->multipleRule);
        self::assertTrue($reloaded->getSettings()->shuffleQuestions);

        $items = $reloaded->getItems()->toArray();
        self::assertSame([Section::class, Question::class, SharedText::class, Question::class, Question::class], array_map(static fn (object $i): string => $i::class, $items));
        self::assertSame([0, 1, 2, 3, 4], array_map(static fn (SubjectItem $i): int => $i->getPosition(), $items));
        self::assertSame(6.0, $reloaded->getTotalPoints());

        $multiple = $reloaded->getQuestions()[1];
        self::assertSame(QuestionType::Multiple, $multiple->getType());
        self::assertTrue($multiple->isGrouped());
        self::assertSame(['$]-\infty\,;-1]$', '$[-1\,;1]$', '$[1\,;+\infty[$'], $multiple->getAnswers()->map(static fn (Answer $a): string => $a->getText())->toArray());
        self::assertTrue($multiple->hasCorrectAnswer());
        self::assertSame(6, $reloaded->getQuestions()[2]->getLines());
    }

    public function testSlugIsUniquePerTeacher(): void
    {
        self::bootKernel();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $slugger = self::slugger();
        $teacher = self::createTeacher();
        $colleague = self::createTeacher();

        $slugs = [];
        foreach ([$teacher, $teacher, $colleague] as $owner) {
            $exam = new Exam($owner, 'Probabilités : contrôle n°3 !');
            $slugger->assign($exam);
            $entityManager->persist($exam);
            $entityManager->flush();
            $slugs[] = $exam->getSlug();
        }

        self::assertSame(['probabilites-controle-n-3', 'probabilites-controle-n-3-2', 'probabilites-controle-n-3'], $slugs);
    }

    public function testDeletingATeacherDeletesTheirExams(): void
    {
        self::bootKernel();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $teacher = self::createTeacher();
        $exam = (new Exam($teacher, 'À supprimer'))->setSlug('a-supprimer');
        $exam->addItem((new Question())->addAnswer(new Answer('Oui', true)));
        $entityManager->persist($exam);
        $entityManager->flush();
        $examId = $exam->getId();

        $entityManager->getConnection()->executeStatement('DELETE FROM app_user WHERE id = ?', [$teacher->getId()]);

        self::assertSame(0, (int) $entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM subject_item WHERE exam_id = ?', [$examId]));
    }

    private static function slugger(): ExamSlugger
    {
        return new ExamSlugger(new AsciiSlugger('fr'), static::getContainer()->get(ExamRepository::class));
    }
}
