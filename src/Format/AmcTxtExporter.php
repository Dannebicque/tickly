<?php

declare(strict_types=1);

namespace App\Format;

use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;
use App\Exam\QuestionType;
use App\Grading\Amc\AmcScorer;
use App\Grading\Amc\ScoringException;
use App\Grading\ExamScoring;
use App\Grading\ScoringStrategies;

/**
 * Écrit le sujet au format AMC-TXT, barèmes compris, pour le reprendre dans Auto Multiple Choice.
 *
 * Chaque question reçoit son barème complet (règle de l'épreuve, épreuve, section et question empilées) :
 * AMC n'a ni barème par section ni les règles de Tickly. Les textes communs deviennent des commentaires,
 * les sections des groupes, les questions rédigées des questions ouvertes avec leurs cases de notation.
 */
final class AmcTxtExporter
{
    public function export(Exam $exam): string
    {
        $scoring = new ExamScoring($exam);
        $out = [
            '# Sujet exporté par Tickly, à ouvrir avec Auto Multiple Choice (format AMC-TXT)',
            'Title: '.self::line($exam->getTitle()),
            'Lang: FR',
            '',
        ];
        $inGroup = false;
        foreach ($exam->getItems() as $item) {
            if ($item instanceof Section) {
                if ($inGroup) {
                    $out[] = '*)';
                }
                $out[] = '*( '.self::text($item->getTitle());
                $out[] = '';
                $inGroup = true;
            } elseif ($item instanceof SharedText) {
                $out[] = '# Texte commun : '.self::line($item->getHeading());
                foreach (preg_split('/\R/u', $item->getBody()) ?: [] as $line) {
                    $out[] = '# '.$line;
                }
                $out[] = '';
            } elseif ($item instanceof Question) {
                array_push($out, ...$this->question($item, $scoring), ...['']);
            }
        }
        if ($inGroup) {
            $out[] = '*)';
        }

        return rtrim(implode("\n", $out))."\n";
    }

    /** @return list<string> */
    private function question(Question $question, ExamScoring $scoring): array
    {
        $statement = self::text($question->getStatement());
        if (QuestionType::Open === $question->getType()) {
            $lines = [\sprintf('*<lines=%d> %s', $question->getLines() ?? 5, $statement)];
            $steps = [];
            $inc = $question->getPoints() > 4 ? 1.0 : 0.5;
            for ($v = 0.0; $v <= $question->getPoints() + 1e-9; $v += $inc) {
                $steps[] = $v;
            }
            foreach ($steps as $i => $value) {
                $number = ScoringStrategies::number($value);
                $lines[] = \sprintf('%s[%s]{%s} %s', $i === \count($steps) - 1 ? '+' : '-', $number, $number, str_replace('.', ',', $number));
            }

            return $lines;
        }

        try {
            $strategy = (new AmcScorer())->flatten($scoring->question($question));
        } catch (ScoringException) {
            $strategy = $question->getScoring();
        }
        $lines = [(QuestionType::Multiple === $question->getType() ? '**' : '*').('' !== $strategy ? '{'.$strategy.'}' : '').' '.$statement];
        foreach ($question->getAnswers() as $answer) {
            $lines[] = ($answer->isCorrect() ? '+' : '-').('' !== $answer->getScoring() ? '{'.$answer->getScoring().'}' : '').' '.self::text($answer->getText());
        }

        return $lines;
    }

    /** Texte sur une ligne, formules $…$ écrites [[…]] comme dans AMC-TXT. */
    private static function text(string $text): string
    {
        return (string) preg_replace('/\$(.+?)\$/u', '[[$1]]', self::line($text));
    }

    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s*\R\s*/u', ' ', $text));
    }
}
