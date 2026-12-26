<?php

declare(strict_types=1);

namespace App\Demo;

use App\Deposit\DepositPageState;
use App\Deposit\PendingReason;
use App\Entity\Exam;
use App\Entity\QuestionProposal;
use App\Entity\ScanDeposit;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Entity\StudentList;
use App\Entity\User;
use App\Exam\QuestionType;
use App\Exam\SubjectMapper;
use App\Print\CopyBuilder;
use App\Repository\ExamRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajoute à un compte les épreuves d'exemple de DemoData.
 * Les épreuves déjà présentes (même identifiant) sont laissées telles quelles.
 */
final readonly class DemoLoader
{
    public function __construct(
        private DemoData $demo,
        private ExamRepository $exams,
        private SubjectMapper $subjectMapper,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return int nombre d'épreuves ajoutées */
    public function load(User $user): int
    {
        $added = 0;
        $derivation = null;
        foreach ($this->demo->exams() as $data) {
            if ($this->exams->slugExists($user, $data['slug'])) {
                continue;
            }
            $exam = (new Exam($user, $data['title']))
                ->setSlug($data['slug'])
                ->setStepsDone($data['stepsDone'])
                ->setExamDate(null === $data['date'] ? null : new \DateTimeImmutable($data['date']));
            if ($data['withSubject']) {
                $this->subjectMapper->replace($exam, $this->demo->subject());
            }
            $this->entityManager->persist($exam);
            if ('r101' === $data['slug']) {
                $this->entityManager->persist(new QuestionProposal($exam, 'Assistant de démonstration', $this->demo->proposal(), 'Questions tirées du chapitre 3. À vérifier : le vocabulaire de la question 2.'));
            }
            if ('derivation' === $data['slug']) {
                $this->entityManager->persist($this->scans($exam));
                $exam->setStudentList($this->studentList($user));
                $derivation = $exam;
            }
            ++$added;
        }
        $this->entityManager->flush();
        if (null !== $derivation) {
            $this->entityManager->persist($this->deposit($user, (int) $derivation->getId()));
            $this->entityManager->flush();
        }

        return $added;
    }

    /** La classe des données d'exemple, celle des numéros lus sur les scans d'exemple. */
    private function studentList(User $user): StudentList
    {
        $list = new StudentList($user, '1re spé maths, groupes A et B');
        foreach ($this->demo->students() as $student) {
            $list->addStudent($student['lastName'], $student['firstName'], $student['num']);
        }
        $this->entityManager->persist($list);

        return $list;
    }

    /** Un dépôt depuis l'accueil déjà trié, sans fichier ni aperçu sur le disque : deux pages à rattacher à la main. */
    private function deposit(User $user, int $examId): ScanDeposit
    {
        $deposit = new ScanDeposit($user, 'copieur-salle-C.pdf', 'exemple.pdf');
        $pages = [];
        foreach ([1, 2, 3, 4] as $n) {
            $pages[] = ScanDeposit::newPage($n, DepositPageState::Attached, exam: $examId, copy: intdiv($n + 1, 2) + 51, page: 2 - $n % 2);
        }
        $pages[] = ScanDeposit::newPage(5, DepositPageState::Blank);
        $pages[] = ScanDeposit::newPage(6, DepositPageState::Pending, PendingReason::Unreadable);
        $pages[] = ScanDeposit::newPage(7, DepositPageState::Pending, PendingReason::Unknown, copy: 3, page: 1);
        $deposit->markSorted($pages);

        return $deposit;
    }

    /** Un fichier de scans déjà lu, sans fichier ni image sur le disque. */
    private function scans(Exam $exam): ScanFile
    {
        $file = new ScanFile($exam, 'copieur-salle-B.pdf', 'exemple.pdf');
        $file->startReading();
        $pages = $this->demo->scanPages();
        foreach ([...$pages, ...$this->answerPages($exam, $pages)] as $result) {
            $file->addPage(ScanPage::fromReading($file, $result));
        }
        $file->markRead();

        return $file;
    }

    /**
     * Page de réponses de chaque copie, cochée d'après les résultats simulés de l'élève (DemoData::students) :
     * l'écran Notes du compte de démonstration a des notes à montrer. Les questions déjà présentes dans les
     * pages d'exemple (points à vérifier) ne sont pas reprises.
     *
     * @param list<array<string, mixed>> $examples
     *
     * @return list<array<string, mixed>>
     */
    private function answerPages(Exam $exam, array $examples): array
    {
        $covered = [];
        foreach ($examples as $page) {
            foreach ($page['boxes'] as $box) {
                if ('answer' === $box['kind']) {
                    $covered[$page['copy']][$box['question']] = true;
                }
            }
        }

        $pages = [];
        $filePage = \count($examples);
        foreach ($this->demo->copyStudents() as $copy => $student) {
            $boxes = [];
            foreach (CopyBuilder::answerKey($exam, $copy) as $number => $key) {
                if (isset($covered[$copy][$number])) {
                    continue;
                }
                $question = $key['question'];
                $earned = $student['points'][$key['index'] - 1] ?? 0.0;
                $y = 20.0 + $number * 12;
                if (QuestionType::Open === $question->getType()) {
                    foreach (CopyBuilder::gradingSteps($question->getPoints()) as $i => $step) {
                        $boxes[] = self::box('grade', 30.0 + $i * 9, $y, abs($step - $earned) < 0.01) + ['question' => $number, 'value' => str_replace('.', ',', (string) $step)];
                    }
                    continue;
                }
                $answers = $question->getAnswers()->getValues();
                $full = $earned >= $question->getPoints() - 0.01;
                $mistake = false;
                foreach ($key['order'] as $shown => $original) {
                    $correct = $answers[$original]->isCorrect();
                    // Points pleins : les bonnes cases. Sinon, réponse unique : la première case fausse ;
                    // plusieurs réponses : les bonnes cases, sauf la première, oubliée
                    if ($full) {
                        $checked = $correct;
                    } elseif (QuestionType::Single === $question->getType()) {
                        $checked = !$correct && !$mistake;
                        $mistake = $mistake || $checked;
                    } else {
                        $checked = $correct && $mistake;
                        $mistake = $mistake || $correct;
                    }
                    $boxes[] = self::box('answer', 30.0 + $shown * 14, $y, $checked) + ['question' => $number, 'answer' => $shown, 'type' => $question->getType()->value];
                }
            }
            $pages[] = ['filePage' => ++$filePage, 'status' => 'ok', 'copy' => $copy, 'page' => 2, 'confidence' => 1.0, 'boxes' => $boxes, 'review' => [], 'studentNumber' => null];
        }

        return $pages;
    }

    /** @return array<string, mixed> */
    private static function box(string $kind, float $x, float $y, bool $checked): array
    {
        return ['kind' => $kind, 'x' => $x, 'y' => $y, 'size' => 4.6, 'fill' => $checked ? 0.8 : 0.0, 'state' => $checked ? 'checked' : 'empty', 'confidence' => 1.0];
    }
}
