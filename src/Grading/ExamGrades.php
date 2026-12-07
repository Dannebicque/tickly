<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Exam;
use App\Entity\ScanPage;
use App\Exam\FinalGrade;
use App\Grading\Amc\AmcScorer;
use App\Identification\ExamIdentifier;
use App\Identification\IdentityMode;
use App\Print\CopyBuilder;
use App\Repository\ScanFileRepository;
use App\Scan\ScanPageStatus;

/**
 * Calcule les notes d'une épreuve : copies identifiées, cases lues et décisions de la vérification, barème.
 *
 * La copie est reconstruite à partir de la graine (ordre des questions et des réponses) : les notes
 * supposent que le sujet n'a pas changé depuis l'impression.
 */
final readonly class ExamGrades
{
    public function __construct(
        private ExamIdentifier $identifier,
        private ScanFileRepository $scanFiles,
    ) {
    }

    /** null sans liste d'élèves rattachée. */
    public function of(Exam $exam): ?GradeSheet
    {
        $result = $this->identifier->identify($exam);
        if (null === $result) {
            return null;
        }
        $identification = $result['identification'];

        $pagesByCopy = $this->pagesByCopy($exam);

        $questions = $exam->getQuestions();
        $examScoring = new ExamScoring($exam);
        $maxPoints = $examScoring->total();
        $finalGrade = $exam->getScoring()->finalGrade;
        $absences = $exam->getAbsences();

        $rows = [];
        foreach ($exam->getStudentList()?->getStudents() ?? [] as $student) {
            $copy = $identification->copyOf((int) $student->getId());
            if (null === $copy) {
                $rows[] = new StudentGrade($student, null, $absences[(int) $student->getId()] ?? null, [], 0.0, null);
                continue;
            }
            $scores = $this->scores($exam, $examScoring, $copy, $pagesByCopy[$copy] ?? []);
            $total = max(0.0, array_sum(array_map(static fn (QuestionScore $s): float => $s->points, $scores)));
            $rows[] = new StudentGrade($student, $copy, null, $scores, round($total, 2), self::finalGrade($total, $maxPoints, $finalGrade));
        }

        return new GradeSheet(
            $questions,
            $rows,
            $maxPoints,
            FinalGrade::RawPoints === $finalGrade ? $maxPoints : 20.0,
            $identification->count(IdentityMode::Conflict, IdentityMode::Unknown, IdentityMode::Missing, IdentityMode::Ignored),
        );
    }

    /**
     * Pages reconnues de chaque copie, dans l'ordre des dépôts.
     *
     * @return array<int, list<ScanPage>> par numéro de copie
     */
    public function pagesByCopy(Exam $exam): array
    {
        $pagesByCopy = [];
        foreach ($this->scanFiles->findByExam($exam) as $file) {
            foreach ($file->getPages() as $page) {
                if (ScanPageStatus::Ok === $page->getStatus() && null !== $page->getCopyNumber()) {
                    $pagesByCopy[$page->getCopyNumber()][] = $page;
                }
            }
        }

        return $pagesByCopy;
    }

    public static function finalGrade(float $total, float $maxPoints, FinalGrade $rule): float
    {
        if (FinalGrade::RawPoints === $rule || $maxPoints <= 0) {
            return round($total, 2);
        }
        $steps = FinalGrade::OutOf20Half === $rule ? 2 : 4;

        return round($total / $maxPoints * 20 * $steps) / $steps;
    }

    /**
     * @param list<ScanPage> $pages
     *
     * @return list<QuestionScore> par question, dans l'ordre du sujet
     */
    private function scores(Exam $exam, ExamScoring $examScoring, int $copy, array $pages): array
    {
        $marks = CopyMarks::of($pages);
        $scores = array_fill(0, \count($exam->getQuestions()), new QuestionScore(0.0, QuestionScore::BLANK));
        $scorer = new AmcScorer();
        foreach (CopyBuilder::answerKey($exam, $copy) as $number => $key) {
            $mark = $marks[$number] ?? ['answers' => [], 'grades' => [], 'doubtful' => false];
            $scores[$key['index'] - 1] = Grader::score($key['question'], $key['order'], $mark['answers'], $mark['grades'], $mark['doubtful'], $examScoring->question($key['question']), $scorer);
        }

        return $scores;
    }
}
