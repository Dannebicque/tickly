<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\ScanPage;
use App\Exam\FinalGrade;
use App\Exam\QuestionCounting;
use App\Identification\ExamIdentifier;
use App\Identification\IdentityMode;
use App\Print\CopyBuilder;
use App\Print\CopyGenerator;
use App\Print\CopyLayout;
use App\Repository\ScanFileRepository;
use App\Scan\ScanPageStatus;
use App\Scan\ScanSummary;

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
        private CopyGenerator $copies,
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
        $missingPages = $this->missingPages($exam);

        $questions = $exam->getQuestions();
        $examScoring = new ExamScoring($exam);
        $rule = FinalMarks::of($exam->getScoring());
        $detailed = FinalGrade::Detailed === $exam->getScoring()->finalGrade;
        // Une question retirée des notes ne compte ni dans les points, ni dans le total
        $countings = array_intersect_key($exam->getQuestionCountings(), $questions);
        $maxByQuestion = array_map(
            static fn (Question $q, int $i): float => QuestionCounting::Excluded === ($countings[$i] ?? null) ? 0.0 : $examScoring->max($q),
            $questions,
            array_keys($questions),
        );
        $maxPoints = (float) array_sum($maxByQuestion);
        $absences = $exam->getAbsences();

        $rows = [];
        foreach ($exam->getStudentList()?->getStudents() ?? [] as $student) {
            $copy = $identification->copyOf((int) $student->getId());
            if (null === $copy) {
                $rows[] = new StudentGrade($student, null, $absences[(int) $student->getId()] ?? null, [], 0.0, null);
                continue;
            }
            $scores = $this->scores($exam, $examScoring, $copy, $pagesByCopy[$copy] ?? []);
            foreach ($countings as $i => $counting) {
                $scores[$i] = QuestionCounting::Granted === $counting
                    ? new QuestionScore($maxByQuestion[$i], QuestionScore::GRANTED)
                    : new QuestionScore(0.0, QuestionScore::EXCLUDED);
            }
            [$total, $max] = self::total($scores, $maxByQuestion, $rule->allowEmpty);
            // Règles simples : total ramené à 0 comme avant ; réglage détaillé : plancher de la note seulement
            $total = $detailed ? $total : max(0.0, $total);
            $rows[] = new StudentGrade($student, $copy, null, $scores, round($total, 2), $rule->mark($total, $max), $missingPages[$copy] ?? []);
        }

        return new GradeSheet(
            $questions,
            $rows,
            $maxByQuestion,
            array_keys(array_filter($countings, static fn (QuestionCounting $c): bool => QuestionCounting::Excluded === $c)),
            $maxPoints,
            $rule->scale($maxPoints),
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

    /**
     * Pages à cases qui manquent ou restent illisibles, pour chaque copie reçue. Rien si la mise en page
     * des copies n'est plus connue (copies retirées).
     *
     * @return array<int, list<int>> par numéro de copie
     */
    private function missingPages(Exam $exam): array
    {
        $answerPages = CopyLayout::fromFile($this->copies->storedLayout($exam))?->answerPages();
        $missing = [];
        foreach (ScanSummary::of($this->scanFiles->findByExam($exam), $answerPages)->incomplete as $copy) {
            $pages = [...$copy['missing'], ...$copy['unreadable']];
            sort($pages);
            $missing[$copy['copy']] = $pages;
        }

        return $missing;
    }

    /**
     * Total des points et total maximum d'une copie. Jusqu'à $allowEmpty questions
     * laissées sans réponse sont retirées des deux, en commençant par celles qui valent le plus.
     *
     * @param list<QuestionScore> $scores
     * @param list<float>         $maxByQuestion
     *
     * @return array{float, float}
     */
    public static function total(array $scores, array $maxByQuestion, int $allowEmpty = 0): array
    {
        $kept = array_keys($scores);
        if ($allowEmpty > 0) {
            $empty = array_values(array_filter($kept, static fn (int $i): bool => $scores[$i]->empty));
            usort($empty, static fn (int $a, int $b): int => ($maxByQuestion[$b] ?? 0) <=> ($maxByQuestion[$a] ?? 0));
            $kept = array_values(array_diff($kept, \array_slice($empty, 0, $allowEmpty)));
        }

        return [
            (float) array_sum(array_map(static fn (int $i): float => $scores[$i]->points, $kept)),
            (float) array_sum(array_map(static fn (int $i): float => $maxByQuestion[$i] ?? 0.0, $kept)),
        ];
    }

    /**
     * @param list<ScanPage> $pages
     *
     * @return list<QuestionScore> par question, dans l'ordre du sujet
     */
    private function scores(Exam $exam, ExamScoring $examScoring, int $copy, array $pages): array
    {
        $marks = CopyMarks::of($pages);
        $scores = array_fill(0, \count($exam->getQuestions()), new QuestionScore(0.0, QuestionScore::BLANK, true));
        foreach (CopyBuilder::answerKey($exam, $copy) as $number => $key) {
            $mark = $marks[$number] ?? ['answers' => [], 'grades' => [], 'doubtful' => false];
            $scores[$key['index'] - 1] = Grader::score($key['question'], $key['order'], $mark['answers'], $mark['grades'], $mark['doubtful'], $examScoring->question($key['question']));
        }

        return $scores;
    }
}
