<?php

declare(strict_types=1);

namespace App\Format;

use App\Entity\Appendix;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;
use App\Exam\AnswerLines;
use App\Exam\AnswerSheet;
use App\Exam\Appendices;
use App\Exam\QuestionType;
use App\Exam\RichText;
use App\Grading\ExamScoring;
use App\Grading\Rules\QuestionScorer;
use App\Grading\Rules\RuleException;
use App\Grading\Rules\RuleSet;
use App\Grading\ScoringStrategies;

/**
 * Écrit le sujet au format AMC-TXT, barèmes compris, pour le reprendre dans Auto Multiple Choice.
 *
 * Chaque question reçoit son barème effectif (règle de l'épreuve, épreuve, section et question réunies),
 * traduit dans la syntaxe d'AMC (AmcScoring) : AMC n'a ni barème par section ni les règles de Tickly.
 * Un réglage sans équivalent est signalé en commentaire au-dessus de la question. Les réglages de l'épreuve
 * (mélange, feuille réponse, chiffres du numéro) et l'ordre fixe des sections et des réponses sont repris. Les textes communs deviennent des commentaires,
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
            'Code: '.$exam->getSettings()->idDigits,
            'ShuffleQuestions: '.($exam->getSettings()->shuffleQuestions ? 1 : 0),
            'SeparateAnswerSheet: '.(AnswerSheet::Separate === $exam->getSettings()->answerSheet ? 1 : 0),
            '',
        ];
        $inGroup = false;
        $letters = Appendices::letters($exam);
        foreach ($exam->getItems() as $item) {
            if ($item instanceof Section) {
                if ($inGroup) {
                    $out[] = '*)';
                }
                // Consigne sur la même ligne que le titre, en gras : AMC l'imprime en tête du groupe
                $title = self::text($item->getTitle(), $letters);
                $intro = self::text($item->getIntro(), $letters);
                $out[] = '*('.($item->hasQuestionsInOrder() ? '[shuffle=false]' : '').' '.('' !== $intro ? ('' !== $title ? '[*'.$title.'*] ' : '').$intro : $title);
                $out[] = '';
                $inGroup = true;
            } elseif ($item instanceof SharedText) {
                $out[] = '# Texte commun : '.self::line($item->getHeading());
                foreach (preg_split('/\R/u', $item->getBody()) ?: [] as $line) {
                    $out[] = '# '.$line;
                }
                $out[] = '';
            } elseif ($item instanceof Question) {
                array_push($out, ...$this->question($item, $scoring, $letters), ...['']);
            } elseif ($item instanceof Appendix) {
                // AMC-TXT n'a pas d'annexe : gardée en commentaire, comme un texte commun
                $out[] = \sprintf('# Annexe %s : %s', $letters[$item->getKey()] ?? '?', self::line($item->getTitle()));
                foreach (preg_split('/\R/u', $item->getBody()) ?: [] as $line) {
                    $out[] = '# '.$line;
                }
                $out[] = '';
            }
        }
        if ($inGroup) {
            $out[] = '*)';
        }

        return rtrim(implode("\n", $out))."\n";
    }

    /**
     * @param array<string, string> $letters lettre de chaque annexe, par clé
     *
     * @return list<string>
     */
    private function question(Question $question, ExamScoring $scoring, array $letters): array
    {
        $statement = self::text($question->getStatement(), $letters);
        if (QuestionType::Open === $question->getType()) {
            $open = AnswerLines::of($question);
            $lines = [\sprintf('*<lines=%d,lineheight=%s,dots=%s> %s', $open->count, AnswerLines::amcLength($open->height), $open->dots ? 'true' : 'false', $statement)];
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

        $single = QuestionType::Single === $question->getType();
        $skipped = [];
        try {
            [$strategy, $skipped] = AmcScoring::toAmc((new QuestionScorer())->effective($scoring->question($question)), $single, $question->getPoints());
        } catch (RuleException $e) {
            $strategy = '';
            $skipped[] = 'barème illisible ('.$e->getMessage().')';
        }
        $answers = [];
        foreach ($question->getAnswers() as $answer) {
            $own = '';
            if ('' !== trim($answer->getScoring())) {
                try {
                    [$own, $more] = AmcScoring::toAmc(RuleSet::parse($answer->getScoring(), true), $single, $question->getPoints(), true);
                    array_push($skipped, ...$more);
                } catch (RuleException $e) {
                    $skipped[] = 'barème de réponse illisible ('.$e->getMessage().')';
                }
            }
            $answers[] = ($answer->isCorrect() ? '+' : '-').('' !== $own ? '{'.$own.'}' : '').' '.self::text($answer->getText(), $letters);
        }
        $lines = array_map(static fn (string $s): string => '# Barème non exporté : '.self::line($s), $skipped);
        $lines[] = ($single ? '*' : '**').($question->hasAnswersInOrder() ? '[ordered]' : '').('' !== $strategy ? '{'.$strategy.'}' : '').' '.$statement;

        return [...$lines, ...$answers];
    }

    /**
     * Texte sur une ligne, formules $…$ écrites [[…]], gras [*…*], italique [_…_] et code écrit [|…|] comme dans AMC-TXT.
     * Un bloc de code y perd ses sauts de ligne : chaque ligne devient un [|…|].
     * Une image est remplacée par sa description : le fichier ne part pas avec le texte.
     * Un renvoi à une annexe devient « annexe A ».
     *
     * @param array<string, string> $letters lettre de chaque annexe, par clé
     */
    private static function text(string $text, array $letters = []): string
    {
        $out = '';
        foreach (RichText::tokens($text) as $token) {
            if (isset($token['t'])) {
                foreach (RichText::emphasis($token['t']) as [$part, $style]) {
                    $part = (string) preg_replace(['/\s*\R\s*/u', '/\$(.+?)\$/u'], [' ', '[[$1]]'], $part);
                    $out .= match ($style) {
                        'b' => '[*'.$part.'*]',
                        'i' => '[_'.$part.'_]',
                        default => $part,
                    };
                }
            } elseif (isset($token['ref'])) {
                $out .= 'annexe '.($letters[$token['ref']] ?? '?');
            } elseif (isset($token['img'])) {
                // Le fichier n'accompagne pas le texte : on garde la description
                $out .= '(image : '.self::line($token['alt']).')';
            } elseif ($token['b']) {
                $lines = array_filter(array_map('trim', preg_split('/\R/u', $token['c']) ?: []), static fn (string $l): bool => '' !== $l);
                $out = rtrim($out).' '.implode(' ', array_map(static fn (string $l): string => '[|'.$l.'|]', $lines)).' ';
            } else {
                $out .= '[|'.$token['c'].'|]';
            }
        }

        return trim($out);
    }

    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s*\R\s*/u', ' ', $text));
    }
}
