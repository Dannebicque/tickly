<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Exam;
use App\Entity\Scoring;
use App\Entity\Section;
use App\Exam\FinalGrade;
use App\Exam\MarkRounding;
use App\Exam\MultipleChoiceRule;
use App\Exam\QuestionCounting;
use App\Exam\QuestionType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Tout ce qui fait les notes d'une épreuve sans changer ses copies : règles, note finale, et pour chaque
 * question ses points, ses bonnes réponses, son barème et sa place dans les notes.
 *
 * Sert à essayer un barème (GradingTrials), à le comparer (GradingComparison) et à garder les barèmes
 * précédents (GradingVersion). Les positions sont celles du sujet : il ne doit pas avoir changé entre-temps
 * (GradingTrials::subjectFingerprint).
 */
final class GradingSettings
{
    /**
     * @param list<QuestionAdjustment>                      $questions dans l'ordre du sujet
     * @param list<array{single: string, multiple: string}> $sections  barèmes des sections (réglés dans l'éditeur)
     */
    public function __construct(
        #[Assert\Valid]
        public Scoring $scoring,
        #[Assert\Valid]
        public array $questions,
        public array $sections,
    ) {
    }

    public static function fromExam(Exam $exam): self
    {
        $countings = $exam->getQuestionCountings();
        $questions = [];
        foreach ($exam->getQuestions() as $i => $question) {
            $correct = [];
            $answerScoring = [];
            foreach ($question->getAnswers()->getValues() as $position => $answer) {
                if ($answer->isCorrect()) {
                    $correct[] = $position;
                }
                $answerScoring[] = $answer->getScoring();
            }
            $questions[] = new QuestionAdjustment($question->getPoints(), $countings[$i] ?? QuestionCounting::Counted, $question->getScoring(), $correct, $answerScoring);
        }

        return new self(clone $exam->getScoring(), $questions, array_map(
            static fn (Section $s): array => ['single' => $s->getScoringSingle(), 'multiple' => $s->getScoringMultiple()],
            self::sections($exam),
        ));
    }

    /** Applique ces réglages à l'épreuve, sans enregistrer. */
    public function applyTo(Exam $exam): void
    {
        $questions = $exam->getQuestions();
        $sections = self::sections($exam);
        if (\count($questions) !== \count($this->questions) || \count($sections) !== \count($this->sections)) {
            throw new \LogicException('Ces réglages viennent d\'un autre sujet.');
        }

        foreach (get_object_vars($this->scoring) as $property => $value) {
            $exam->getScoring()->{$property} = $value;
        }
        foreach ($sections as $i => $section) {
            $section->setScoring($this->sections[$i]['single'], $this->sections[$i]['multiple']);
        }
        $countings = [];
        foreach ($questions as $i => $question) {
            $adjustment = $this->questions[$i];
            // Les cases d'une question rédigée dépendent de ses points : ils restent ceux de la copie
            if (QuestionType::Open !== $question->getType()) {
                $question->setPoints($adjustment->points ?? $question->getPoints());
            }
            $question->setScoring($adjustment->scoring);
            foreach ($question->getAnswers()->getValues() as $position => $answer) {
                $answer->setCorrect(\in_array($position, $adjustment->correct, true));
                $answer->setScoring($adjustment->answerScoring[$position] ?? '');
            }
            $countings[$i] = $adjustment->counting;
        }
        $exam->setQuestionCountings($countings);
    }

    /** @return array<string, mixed> données simples, pour la session et la base */
    public function toArray(): array
    {
        return [
            'scoring' => array_map(static fn (mixed $v): mixed => $v instanceof \BackedEnum ? $v->value : $v, get_object_vars($this->scoring)),
            'questions' => array_map(static fn (QuestionAdjustment $q): array => $q->toArray(), $this->questions),
            'sections' => $this->sections,
        ];
    }

    /** @param array<string, mixed> $data résultat de toArray() */
    public static function fromArray(array $data): self
    {
        $scoring = new Scoring();
        foreach ($data['scoring'] as $property => $value) {
            if (property_exists($scoring, $property)) {
                $scoring->{$property} = match ($property) {
                    'multipleRule' => MultipleChoiceRule::from($value),
                    'finalGrade' => FinalGrade::from($value),
                    'markRounding' => MarkRounding::from($value),
                    default => $value,
                };
            }
        }

        return new self($scoring, array_map(static fn (array $q): QuestionAdjustment => new QuestionAdjustment(
            $q['points'],
            QuestionCounting::from($q['counting']),
            $q['scoring'],
            $q['correct'],
            $q['answerScoring'],
        ), $data['questions']), $data['sections']);
    }

    public function equals(self $other): bool
    {
        return $this->signature() === $other->signature();
    }

    public function signature(): string
    {
        $data = $this->toArray();
        // L'ordre des clés ne compte pas, et 1.0 s'écrit comme 1
        ksort($data['scoring']);

        return sha1(json_encode($data, \JSON_THROW_ON_ERROR));
    }

    /** @return list<Section> */
    private static function sections(Exam $exam): array
    {
        return array_values(array_filter($exam->getItems()->toArray(), static fn (object $item): bool => $item instanceof Section));
    }
}
