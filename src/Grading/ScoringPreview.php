<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Answer;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Scoring;
use App\Exam\QuestionType;
use App\Grading\Amc\AmcQuestion;
use App\Grading\Amc\AmcScore;
use App\Grading\Amc\AmcScorer;
use App\Grading\Amc\ScoringException;

/**
 * Aperçu d'un barème : les points obtenus pour quelques façons typiques de cocher une question.
 *
 * L'exemple est la première question du type dans le sujet, ou une question fictive s'il n'y en a pas.
 *
 * @phpstan-type PreviewRow array{label: string, boxes: string, points: float|null, note: string}
 * @phpstan-type Preview array{title: string, example: bool, statement: string, answers: list<array{letter: string, correct: bool}>, max: float|null, rows: list<PreviewRow>, error: string|null}
 */
final class ScoringPreview
{
    private const string LETTERS = 'ABCDEFGHIJ';

    /** @return list<Preview> une réponse unique, puis plusieurs réponses */
    public function of(Exam $exam, ?Scoring $scoring = null): array
    {
        $examScoring = new ExamScoring($exam, $scoring);
        $previews = [];
        foreach ([QuestionType::Single, QuestionType::Multiple] as $type) {
            $question = null;
            foreach ($exam->getQuestions() as $candidate) {
                if ($candidate->getType() === $type && $candidate->getAnswers()->count() > 1 && $candidate->hasCorrectAnswer()) {
                    $question = $candidate;
                    break;
                }
            }
            $example = null === $question;
            $question ??= self::example($type);
            $amc = $example
                ? ScoringStrategies::question($question, $scoring ?? $exam->getScoring())
                : $examScoring->question($question);
            $previews[] = $this->preview($question, $amc, $example);
        }

        return $previews;
    }

    /** @return Preview */
    public function preview(Question $question, AmcQuestion $amc, bool $example = false): array
    {
        $count = \count($amc->correct);
        $right = array_keys(array_filter($amc->correct));
        $wrong = array_keys(array_filter($amc->correct, static fn (bool $c): bool => !$c));

        $cases = [];
        if (!$amc->multiple) {
            $cases[] = ['La bonne réponse', $right];
            if ([] !== $wrong) {
                $cases[] = ['Une mauvaise réponse', [$wrong[0]]];
                $cases[] = ['La bonne et une mauvaise', [$right[0], $wrong[0]]];
            }
            $cases[] = ['Aucune case', []];
        } else {
            $cases[] = ['Toutes les bonnes réponses, rien d\'autre', $right];
            if (\count($right) > 1) {
                $cases[] = ['Une bonne réponse oubliée', \array_slice($right, 1)];
            }
            if ([] !== $wrong) {
                $cases[] = ['Une mauvaise réponse en plus', [...$right, $wrong[0]]];
            }
            if (\count($right) > 1 && [] !== $wrong) {
                $cases[] = ['Une oubliée, une mauvaise en plus', [...\array_slice($right, 1), $wrong[0]]];
            }
            $cases[] = ['Toutes les cases', range(0, $count - 1)];
            $cases[] = ['Aucune case', []];
        }

        $rows = [];
        $error = null;
        $max = null;
        try {
            $max = round((new AmcScorer())->max($amc), 4) + 0.0;
        } catch (ScoringException $e) {
            $error = $e->getMessage();
        }
        foreach ($cases as [$label, $boxes]) {
            $ticked = array_fill(0, $count, false);
            foreach ($boxes as $i) {
                $ticked[$i] = true;
            }
            try {
                $score = (new AmcScorer())->score($amc, $ticked);
                $rows[] = ['label' => $label, 'boxes' => self::letters($boxes), 'points' => round($score->points, 4) + 0.0, 'note' => self::note($score->why)];
            } catch (ScoringException $e) {
                $error ??= $e->getMessage();
                $rows[] = ['label' => $label, 'boxes' => self::letters($boxes), 'points' => null, 'note' => 'Barème impossible à calculer'];
            }
        }

        return [
            'title' => $amc->multiple ? 'Question à plusieurs réponses' : 'Question à une seule réponse',
            'example' => $example,
            'statement' => $question->getStatement(),
            'answers' => array_map(static fn (int $i): array => ['letter' => self::LETTERS[$i] ?? '?', 'correct' => $amc->correct[$i]], range(0, $count - 1)),
            'max' => $max,
            'rows' => $rows,
            'error' => $error,
        ];
    }

    private static function example(QuestionType $type): Question
    {
        $multiple = QuestionType::Multiple === $type;
        $question = new Question($type, 'Exemple', $multiple ? 2.0 : 1.0);
        foreach ($multiple ? [true, false, true, false, false] : [false, true, false, false] as $i => $correct) {
            $question->addAnswer(new Answer('Réponse '.self::LETTERS[$i], $correct));
        }

        return $question;
    }

    /** @param list<int> $boxes */
    private static function letters(array $boxes): string
    {
        sort($boxes);

        return [] === $boxes ? '—' : implode(', ', array_map(static fn (int $i): string => self::LETTERS[$i] ?? '?', $boxes));
    }

    private static function note(string $why): string
    {
        return match ($why) {
            AmcScore::INCOHERENT => 'Réponse incohérente (réglage e)',
            AmcScore::FLOOR => 'Plancher ou plafond atteint (p, P)',
            AmcScore::FORCED => 'Points imposés (force)',
            default => '',
        };
    }
}
