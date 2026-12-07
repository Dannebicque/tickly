<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Exam;
use App\Entity\ScanPage;
use App\Print\CopyBuilder;
use App\Scan\ScanReader;
use App\Scan\ScanReaderException;
use App\Scan\ScanStorage;
use App\Twig\FormatExtension;

/**
 * Copies annotées : chaque page scannée d'un élève, corrigée comme au stylo rouge.
 *
 * - case cochée et juste : coche ; case cochée à tort : croix ; bonne réponse oubliée : cercle ;
 * - note choisie par l'enseignant (question rédigée) : cercle ;
 * - points de chaque question dans la marge, nom, total et note en bas de la première page.
 *
 * Le dessin est fait par le lecteur (scanner/tickly_scanner/annotate.py) sur la page redressée.
 */
final readonly class CopyAnnotator
{
    public function __construct(
        private ScanReader $reader,
        private ScanStorage $storage,
    ) {
    }

    /**
     * Pages annotées des élèves, dans l'ordre donné, en un seul PDF écrit en $output.
     *
     * @param list<StudentGrade>         $rows
     * @param array<int, list<ScanPage>> $pagesByCopy ExamGrades::pagesByCopy
     *
     * @throws ScanReaderException
     */
    public function write(Exam $exam, GradeSheet $sheet, array $rows, array $pagesByCopy, string $output): int
    {
        $pages = [];
        foreach ($rows as $row) {
            if (null !== $row->copy) {
                array_push($pages, ...$this->pages($exam, $sheet, $row, $pagesByCopy[$row->copy] ?? []));
            }
        }
        if ([] === $pages) {
            throw ScanReaderException::unreadable('Aucune page scannée à annoter.');
        }

        return $this->reader->annotate($pages, $output);
    }

    /**
     * Les fichiers de scans de la copie sont encore là (conservation 6 mois).
     *
     * @param list<ScanPage> $pages
     */
    public function isAvailable(array $pages): bool
    {
        foreach ($pages as $page) {
            if ($page->getFile()->isErased()) {
                return false;
            }
        }

        return [] !== $pages;
    }

    /**
     * @param list<ScanPage> $scanPages
     *
     * @return list<array{file: string, page: int, marks: list<array{shape: string, x: float, y: float, size: float}>, texts: list<array{x: float, y: float, text: string, size: float}>}>
     */
    private function pages(Exam $exam, GradeSheet $sheet, StudentGrade $row, array $scanPages): array
    {
        $format = new FormatExtension();
        $key = CopyBuilder::answerKey($exam, (int) $row->copy);
        $scoring = new ExamScoring($exam);

        // Une seule fois chaque page de la copie (un scan en double est ignoré), dans l'ordre
        $byNumber = [];
        foreach ($scanPages as $page) {
            $byNumber[(int) $page->getPage()] ??= $page;
        }
        ksort($byNumber);

        $result = [];
        $labelled = [];
        foreach (array_values($byNumber) as $i => $page) {
            $marks = [];
            $texts = [];
            $singles = [];
            foreach ($page->getDecisions() as $decisionKey => $value) {
                if (str_starts_with((string) $decisionKey, 'q:')) {
                    $singles[(int) substr((string) $decisionKey, 2)] = $value;
                }
            }
            foreach ($page->getBoxes() as $index => $box) {
                $number = $box['question'] ?? null;
                if (!\is_int($number) || !isset($key[$number]) || !\in_array($box['kind'] ?? null, ['answer', 'grade'], true)) {
                    continue;
                }
                $decided = $page->getDecisions()['box:'.$index] ?? null;
                $checked = \is_bool($decided) ? $decided : 'checked' === ($box['state'] ?? 'empty');
                $answer = (int) ($box['answer'] ?? 0);
                if (\array_key_exists($number, $singles) && 'answer' === $box['kind']) {
                    $checked = $singles[$number] === $answer;
                }
                $where = ['x' => (float) $box['x'], 'y' => (float) $box['y'], 'size' => (float) ($box['size'] ?? 4.0)];

                if ('grade' === $box['kind']) {
                    if ($checked) {
                        $marks[] = ['shape' => 'ring', ...$where];
                    }
                } else {
                    $answers = $key[$number]['question']->getAnswers()->getValues();
                    $correct = ($answers[$key[$number]['order'][$answer] ?? -1] ?? null)?->isCorrect() ?? false;
                    $shape = $checked ? ($correct ? 'tick' : 'cross') : ($correct ? 'ring' : null);
                    if (null !== $shape) {
                        $marks[] = ['shape' => $shape, ...$where];
                    }
                }

                // Points de la question, dans la marge, à hauteur de sa première case
                if (!isset($labelled[$number])) {
                    $labelled[$number] = true;
                    $question = $key[$number]['question'];
                    $score = $row->scores[$key[$number]['index'] - 1] ?? null;
                    if (null !== $score) {
                        $texts[] = ['x' => 180.0, 'y' => $where['y'] + 3.5, 'text' => \sprintf('%s / %s', $format->frNumber($score->points), $format->frNumber($scoring->max($question))), 'size' => 10.0];
                    }
                }
            }

            if (0 === $i) {
                $texts[] = ['x' => 22.0, 'y' => 291.0, 'size' => 12.0, 'text' => \sprintf(
                    '%s %s · %s / %s (%s / %s points)',
                    $row->student->getLastName(),
                    $row->student->getFirstName(),
                    $format->frNumber((float) $row->grade),
                    $format->frNumber($sheet->scale),
                    $format->frNumber($row->total),
                    $format->frNumber($sheet->maxPoints),
                )];
            }
            $result[] = ['file' => $this->storage->path($page->getFile()), 'page' => $page->getFilePage(), 'marks' => $marks, 'texts' => $texts];
        }

        return $result;
    }
}
