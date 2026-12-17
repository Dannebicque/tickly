<?php

declare(strict_types=1);

namespace App\Print;

use App\Entity\Appendix;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;
use App\Entity\SubjectItem;
use App\Exam\AnswerLines;
use App\Exam\AnswerSheet;
use App\Exam\Appendices;
use App\Exam\MultipleChoiceRule;
use App\Exam\PaperTemplate;
use App\Exam\QuestionType;
use App\Grading\ExamScoring;
use App\Twig\FormatExtension;
use App\Typst\LatexToTypst;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Prépare les données d'impression d'une épreuve : une entrée par copie,
 * questions et réponses dans l'ordre propre à chaque copie.
 *
 * Le mélange est déterministe : il ne dépend que de la graine de l'épreuve et du
 * numéro de copie. La copie 12 se reconstruit donc à l'identique pour la correction,
 * sans rien stocker d'autre que la graine.
 *
 * Règles du mélange :
 * - les parties (sections) restent dans l'ordre, les questions se mélangent à l'intérieur,
 *   sauf dans une section « questions dans l'ordre » ;
 * - un texte commun et ses questions rattachées bougent ensemble et gardent leur ordre ;
 * - les réponses d'une question se mélangent entre elles, sauf pour une question « réponses dans l'ordre ».
 */
final readonly class CopyBuilder
{
    public const int DEFAULT_COPIES = 30;
    public const int MAX_COPIES = 2000;
    /** QR codes préparés par copie au premier essai : assez pour la plupart des sujets. */
    public const int QR_PAGES = 8;
    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function __construct(private FormatExtension $format)
    {
    }

    public static function copyCount(Exam $exam): int
    {
        return $exam->getSettings()->copies ?? self::DEFAULT_COPIES;
    }

    public static function copyNumber(int $copy): string
    {
        return str_pad((string) $copy, 4, '0', \STR_PAD_LEFT);
    }

    /**
     * Données complètes lues par templates/typst/epreuve.typ.
     *
     * Chaque copie reçoit d'avance les QR codes de ses $qrPages premières pages : le nombre
     * de pages n'est connu qu'après la mise en page. Une copie plus longue fait échouer la
     * compilation (« tickly:qr-pages ») ; CopyGenerator recommence alors avec plus de pages.
     *
     * @param list<int>|null $copies numéros des copies à produire (toutes par défaut)
     *
     * @return array{exam: array<string, mixed>, copies: list<array{no: string, items: list<array<string, mixed>>, key: list<array{q: int, a: list<int>}>, qr: list<list<string>>}>, unknownCommands: list<string>}
     */
    public function build(Exam $exam, ?array $copies = null, int $qrPages = self::QR_PAGES): array
    {
        $converter = new LatexToTypst(Appendices::letters($exam));
        $copies ??= range(1, self::copyCount($exam));

        $data = [];
        foreach ($copies as $copy) {
            $data[] = $this->copy($exam, $copy, $converter) + ['qr' => $this->qrCodes($exam, $copy, $qrPages)];
        }

        return [
            'exam' => $this->header($exam),
            'copies' => $data,
            // Mêmes annexes pour toutes les copies, imprimées après les questions
            'appendices' => array_map(static fn (Appendix $appendix, string $letter): array => [
                'letter' => $letter,
                't' => $converter->segments($appendix->getTitle()),
                'x' => $converter->segments($appendix->getBody()),
            ], Appendices::of($exam), array_values(Appendices::letters($exam))),
            'unknownCommands' => $converter->unknownCommands(),
        ];
    }

    /** @return list<list<string>> un QR code par page, de la page 1 à $pages */
    private function qrCodes(Exam $exam, int $copy, int $pages): array
    {
        return array_map(
            static fn (int $page): array => PageCode::matrix(PageCode::content($exam->getId() ?? 0, $exam->getShuffleSeed(), $copy, $page)),
            range(1, $pages),
        );
    }

    /** @return array{title: string, date: string, code: string, totalPoints: string, questionCount: int, showPoints: bool, large: bool, digits: int, hasMultiple: bool, hasChoices: bool, rules: list<string>, separate: bool} */
    private function header(Exam $exam): array
    {
        $settings = $exam->getSettings();
        $questions = $exam->getQuestions();
        $hasType = static fn (QuestionType $type): bool => [] !== array_filter($questions, static fn (Question $q): bool => $q->getType() === $type);

        return [
            'title' => $exam->getTitle(),
            'date' => null === $exam->getExamDate() ? '' : $this->format->frDate($exam->getExamDate()),
            'code' => \sprintf('E%d', $exam->getId() ?? 0),
            'totalPoints' => $this->format->frNumber((new ExamScoring($exam))->total()),
            'questionCount' => \count($questions),
            'showPoints' => $settings->showPoints,
            'large' => PaperTemplate::Large === $settings->template,
            'digits' => $settings->idDigits,
            'hasMultiple' => $hasType(QuestionType::Multiple),
            'hasChoices' => $hasType(QuestionType::Single) || $hasType(QuestionType::Multiple),
            'rules' => $this->rules($exam, $hasType(QuestionType::Single), $hasType(QuestionType::Multiple)),
            'separate' => AnswerSheet::Separate === $settings->answerSheet,
        ];
    }

    /** @return list<string> phrases de consigne sur le barème */
    private function rules(Exam $exam, bool $hasSingle, bool $hasMultiple): array
    {
        $texts = $this->ruleTexts($exam);

        return array_values(array_filter([$hasSingle ? $texts['u'] : null, $hasMultiple ? $texts['m'] : null]));
    }

    /**
     * Consigne sur le barème, par type de question (u : une réponse, m : plusieurs).
     *
     * @return array{u: string, m: string}
     */
    public function ruleTexts(Exam $exam): array
    {
        $scoring = $exam->getScoring();
        $detailed = new ExamScoring($exam);

        return [
            'u' => match (true) {
                $detailed->isDetailed(QuestionType::Single) => 'Question à une seule réponse : barème précisé par l\'enseignant.',
                $scoring->singleWrongPenalty > 0 => \sprintf('Question à une seule réponse : une mauvaise réponse retire %s point.', $this->format->frNumber($scoring->singleWrongPenalty)),
                default => 'Question à une seule réponse : une mauvaise réponse ne retire pas de point.',
            },
            'm' => $detailed->isDetailed(QuestionType::Multiple)
                ? 'Question à plusieurs réponses : barème précisé par l\'enseignant.'
                : match ($scoring->multipleRule) {
                    MultipleChoiceRule::AllOrNothing => 'Question à plusieurs réponses : tous les points si toutes les cases sont justes, sinon 0.',
                    MultipleChoiceRule::Proportional => 'Question à plusieurs réponses : points au prorata des cases justes, cochées ou laissées vides.',
                    MultipleChoiceRule::PenaltyPerWrongBox => 'Question à plusieurs réponses : chaque case fausse retire des points, sans descendre sous 0.',
                },
        ];
    }

    /**
     * Réglages de l'aperçu de la copie (PaperPreview.vue) : en-tête, identification, consignes,
     * mêmes valeurs que celles imprimées par epreuve.typ.
     *
     * @return array{examTitle: string, examDate: string, examCode: string, digits: int, separate: bool, big: bool, showPoints: bool, rules: array{u: string, m: string}}
     */
    public function previewSettings(Exam $exam): array
    {
        $header = $this->header($exam);

        return [
            'examTitle' => $exam->getTitle(),
            'examDate' => $header['date'],
            'examCode' => $header['code'],
            'digits' => $header['digits'],
            'separate' => $header['separate'],
            'big' => $header['large'],
            'showPoints' => $header['showPoints'],
            'rules' => $this->ruleTexts($exam),
        ];
    }

    /** @return array{no: string, items: list<array<string, mixed>>, key: list<array{q: int, a: list<int>}>} */
    private function copy(Exam $exam, int $copy, LatexToTypst $converter): array
    {
        $items = [];
        $key = [];
        $number = 0;
        $group = null;
        $grouped = [];
        $scoring = new ExamScoring($exam);
        foreach (self::arrangement($exam, $copy) as [$index, $item, $order]) {
            if ($item instanceof Section) {
                $items[] = ['k' => 'sec', 't' => $converter->segments($item->getTitle()), 'x' => $converter->segments($item->getIntro())];
            } elseif ($item instanceof SharedText) {
                $items[] = ['k' => 'grp', 'h' => $converter->segments($item->getHeading()), 'x' => $converter->segments($item->getBody()), 'r' => ''];
                $group = array_key_last($items);
                $grouped = [];
            } elseif ($item instanceof Question) {
                $items[] = $this->question($item, ++$number, $order, $converter, $scoring->max($item));
                $key[] = ['q' => $index, 'a' => $order];
                // Questions rattachées au texte commun : « Questions 4 à 6 » en tête du texte
                if (null !== $group && $item->isGrouped()) {
                    $grouped[] = $number;
                    $items[$group]['r'] = self::questionRange($grouped);
                } else {
                    $group = null;
                }
            }
        }

        return ['no' => self::copyNumber($copy), 'items' => $items, 'key' => $key];
    }

    /**
     * « Question 4 », « Questions 4 à 6 » : comme l'aperçu de l'éditeur (PaperPreview.vue).
     *
     * @param non-empty-list<int> $numbers
     */
    public static function questionRange(array $numbers): string
    {
        $first = min($numbers);
        $last = max($numbers);

        return $last > $first ? \sprintf('Questions %d à %d', $first, $last) : \sprintf('Question %d', $first);
    }

    /** « 1 pt », « 1,5 pts », « 2 pts » : comme pointsLabel() de l'éditeur (subject.js). */
    public function pointsLabel(float $points): string
    {
        return $this->format->frNumber($points).' pt'.($points > 1 ? 's' : '');
    }

    /**
     * Les questions d'une copie, telles qu'imprimées : par numéro sur la copie (à partir de 1),
     * la question, son rang dans le sujet (à partir de 1) et la position d'origine de chaque réponse affichée.
     * Sert à corriger les scans : la copie se reconstruit à partir de la graine.
     *
     * @return array<int, array{question: Question, index: int, order: list<int>}>
     */
    public static function answerKey(Exam $exam, int $copy): array
    {
        $key = [];
        foreach (self::arrangement($exam, $copy) as [$index, $item, $order]) {
            if ($item instanceof Question) {
                $key[\count($key) + 1] = ['question' => $item, 'index' => $index, 'order' => $order];
            }
        }

        return $key;
    }

    /**
     * Ordre des éléments d'une copie : questions et réponses mélangées selon la graine et le numéro de copie.
     *
     * @return list<array{int, SubjectItem, list<int>}> rang de la question dans le sujet (0 hors question), élément, ordre des réponses
     */
    private static function arrangement(Exam $exam, int $copy): array
    {
        $settings = $exam->getSettings();
        $randomizer = new Randomizer(new Xoshiro256StarStar(hash('sha256', $exam->getShuffleSeed().'/'.$copy, true)));

        $arranged = [];
        foreach (self::parts($exam) as [$units, $inOrder]) {
            if ($settings->shuffleQuestions && !$inOrder && \count($units) > 1) {
                $units = $randomizer->shuffleArray($units);
            }
            foreach (array_merge(...$units) as [$index, $item]) {
                $order = [];
                if ($item instanceof Question) {
                    $order = array_keys($item->getAnswers()->getValues());
                    if ($settings->shuffleAnswers && !$item->hasAnswersInOrder() && QuestionType::Open !== $item->getType()) {
                        $order = $randomizer->shuffleArray($order);
                    }
                }
                $arranged[] = [$index, $item, $order];
            }
        }

        return $arranged;
    }

    /**
     * Le sujet découpé en parties, chaque partie en blocs qui se déplacent d'un seul tenant,
     * avec pour chacune l'indication « à garder dans l'ordre ».
     * Chaque élément porte son numéro de question d'origine (0 hors question).
     *
     * @return list<array{list<list<array{int, SubjectItem}>>, bool}>
     */
    private static function parts(Exam $exam): array
    {
        $parts = [[]];
        $questionIndex = 0;
        foreach ($exam->getItems() as $item) {
            $index = $item instanceof Question ? ++$questionIndex : 0;
            $current = \count($parts) - 1;
            if ($item instanceof Appendix) {
                // Imprimée à la fin de la copie, hors du mélange
                continue;
            }
            if ($item instanceof Section) {
                // La section ouvre une nouvelle partie, dont elle reste le titre
                $parts[] = [[[0, $item]]];
                continue;
            }
            if ($item instanceof Question && $item->isGrouped() && [] !== $parts[$current]) {
                $parts[$current][\count($parts[$current]) - 1][] = [$index, $item];
                continue;
            }
            $parts[$current][] = [[$index, $item]];
        }

        // Le titre de section reste en tête : on le sort des blocs mélangés
        $result = [];
        foreach ($parts as $units) {
            if ([] === $units) {
                continue;
            }
            $section = $units[0][0][1] instanceof Section ? $units[0][0][1] : null;
            if (null !== $section) {
                $result[] = [[array_shift($units)], true];
            }
            if ([] !== $units) {
                $result[] = [$units, $section?->hasQuestionsInOrder() ?? false];
            }
        }

        return $result;
    }

    /**
     * @param list<int> $order position d'origine de chaque réponse affichée
     *
     * @return array<string, mixed>
     */
    private function question(Question $question, int $number, array $order, LatexToTypst $converter, float $points): array
    {
        $answers = $question->getAnswers()->getValues();
        $texts = array_map(static fn (int $i): string => $answers[$i]->getText(), $order);
        $longest = [] === $texts ? 0 : max(array_map(static fn (string $t): int => mb_strlen($t), $texts));

        $data = [
            'k' => 'q',
            'n' => $number,
            'ty' => $question->getType()->value,
            'p' => $this->format->frNumber($points),
            'pl' => $this->pointsLabel($points),
            'e' => $converter->segments($question->getStatement()),
            'a' => array_map(static fn (string $t): array => $converter->segments($t), $texts),
            'letters' => array_map(static fn (int $i): string => self::LETTERS[$i], array_keys($texts)),
            'cols' => $longest <= 12 && \count($texts) >= 4 ? 4 : ($longest <= 32 ? 2 : 1),
        ];
        if (QuestionType::Open === $question->getType()) {
            $lines = AnswerLines::of($question);
            $data['l'] = $lines->count;
            $data['lh'] = $lines->height;
            $data['d'] = $lines->dots;
            $data['steps'] = array_map($this->format->frNumber(...), self::gradingSteps($question->getPoints()));
        }

        return $data;
    }

    /**
     * Valeurs de la zone « Réservé à l'enseignant », comme dans l'éditeur (subject.js).
     *
     * @return list<float>
     */
    public static function gradingSteps(float $points): array
    {
        $increment = $points > 4 ? 1.0 : 0.5;
        $steps = [];
        for ($i = 0; $i * $increment <= $points + 1e-9; ++$i) {
            $steps[] = $i * $increment;
        }

        return $steps;
    }
}
