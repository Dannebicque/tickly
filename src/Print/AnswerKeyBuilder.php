<?php

declare(strict_types=1);

namespace App\Print;

use App\Entity\Exam;
use App\Exam\Appendices;
use App\Exam\QuestionType;
use App\Grading\ExamScoring;
use App\Twig\FormatExtension;
use App\Typst\LatexToTypst;

/**
 * Prépare les données du corrigé (templates/typst/corrige.typ) :
 * les bonnes réponses de chaque question du sujet, puis, pour chaque copie,
 * les lettres à cocher question par question, dans l'ordre imprimé sur la copie.
 */
final readonly class AnswerKeyBuilder
{
    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function __construct(private FormatExtension $format)
    {
    }

    /** @return array{exam: array<string, mixed>, questions: list<array<string, mixed>>, copies: list<array{no: string, cells: list<string>, subject: list<int>}>, unknownCommands: list<string>} */
    public function build(Exam $exam): array
    {
        $converter = new LatexToTypst(Appendices::letters($exam));
        $questions = [];
        $scoring = new ExamScoring($exam);
        foreach ($exam->getQuestions() as $i => $question) {
            $correct = [];
            foreach ($question->getAnswers()->getValues() as $answer) {
                if ($answer->isCorrect()) {
                    $correct[] = $converter->segments($answer->getText());
                }
            }
            $questions[] = [
                'n' => $i + 1,
                'p' => $this->format->frNumber($scoring->max($question)),
                'ty' => $question->getType()->value,
                'e' => $converter->segments($question->getStatement()),
                'ok' => $correct,
            ];
        }

        $copies = [];
        for ($copy = 1, $count = CopyBuilder::copyCount($exam); $copy <= $count; ++$copy) {
            $cells = [];
            $subject = [];
            foreach (CopyBuilder::answerKey($exam, $copy) as $entry) {
                $cells[] = self::cell($entry);
                $subject[] = $entry['index'];
            }
            $copies[] = ['no' => CopyBuilder::copyNumber($copy), 'cells' => $cells, 'subject' => $subject];
        }

        return [
            'exam' => [
                'title' => $exam->getTitle(),
                'date' => null === $exam->getExamDate() ? '' : $this->format->frDate($exam->getExamDate()),
                'code' => \sprintf('E%d', $exam->getId() ?? 0),
                'totalPoints' => $this->format->frNumber($scoring->total()),
                'shuffled' => $exam->getSettings()->shuffleQuestions || $exam->getSettings()->shuffleAnswers,
                'shuffledQuestions' => $exam->getSettings()->shuffleQuestions,
            ],
            'questions' => $questions,
            'copies' => $copies,
            'unknownCommands' => $converter->unknownCommands(),
        ];
    }

    /**
     * Lettres des bonnes réponses telles qu'imprimées sur la copie ; « R » pour une question rédigée, « – » sans bonne réponse.
     *
     * @param array{question: \App\Entity\Question, index: int, order: list<int>} $entry
     */
    private static function cell(array $entry): string
    {
        $question = $entry['question'];
        if (QuestionType::Open === $question->getType()) {
            return 'R';
        }
        $answers = $question->getAnswers()->getValues();
        $letters = '';
        foreach ($entry['order'] as $position => $original) {
            if ($answers[$original]->isCorrect()) {
                $letters .= self::LETTERS[$position];
            }
        }

        return '' === $letters ? '–' : $letters;
    }
}
