<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Scoring;
use App\Entity\Section;
use App\Exam\QuestionType;
use App\Grading\Rules\QuestionRules;
use App\Grading\Rules\QuestionScorer;
use App\Grading\Rules\RuleException;
use App\Grading\Rules\RuleSet;

/**
 * Barème de chaque question d'une épreuve, avec sa section, et points maximum qui en découlent.
 *
 * Avec un barème détaillé, une question vaut les points d'une copie parfaite (ou `max`) :
 * ils peuvent différer des points saisis dans l'éditeur, ce que problems() signale.
 */
final class ExamScoring
{
    /** @var array<int, Section> section de chaque question, par spl_object_id */
    private array $sections = [];

    private readonly Scoring $scoring;

    /** @param Scoring|null $scoring barème à essayer à la place de celui de l'épreuve (aperçu avant enregistrement) */
    public function __construct(private readonly Exam $exam, ?Scoring $scoring = null)
    {
        $this->scoring = $scoring ?? $exam->getScoring();
        $section = null;
        foreach ($exam->getItems() as $item) {
            if ($item instanceof Section) {
                $section = $item;
            } elseif ($item instanceof Question && null !== $section) {
                $this->sections[spl_object_id($item)] = $section;
            }
        }
    }

    public function question(Question $question): QuestionRules
    {
        return ScoringStrategies::question($question, $this->scoring, $this->sections[spl_object_id($question)] ?? null);
    }

    public function section(Question $question): ?Section
    {
        return $this->sections[spl_object_id($question)] ?? null;
    }

    /** Points maximum d'une question ; ceux de l'éditeur si son barème ne se calcule pas. */
    public function max(Question $question): float
    {
        if (QuestionType::Open === $question->getType()) {
            return $question->getPoints();
        }
        try {
            return round((new QuestionScorer())->max($this->question($question)), 4) + 0.0;
        } catch (RuleException) {
            return $question->getPoints();
        }
    }

    /** Un barème détaillé (épreuve, section, question ou réponse) s'ajoute-t-il à la règle de l'écran pour ce type de question ? */
    public function isDetailed(QuestionType $type): bool
    {
        foreach ($this->exam->getQuestions() as $question) {
            if ($question->getType() !== $type) {
                continue;
            }
            $rules = $this->question($question);
            if (\count($rules->levels) > 1 || [] !== array_filter($rules->answerRules, static fn (string $s): bool => '' !== trim($s))) {
                return true;
            }
        }

        return false;
    }

    public function total(): float
    {
        return (float) array_sum(array_map($this->max(...), $this->exam->getQuestions()));
    }

    /**
     * Ce qui mérite un coup d'œil : barème illisible, points différents de ceux de l'éditeur.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        foreach ($this->exam->getQuestions() as $i => $question) {
            if (QuestionType::Open === $question->getType()) {
                continue;
            }
            $label = \sprintf('Question %d', $i + 1);
            $rules = $this->question($question);
            foreach ($rules->levels as $level) {
                foreach (RuleSet::problems($level) as $problem) {
                    $problems[] = $label.' : '.$problem;
                }
            }
            foreach ($rules->answerRules as $answer) {
                foreach (RuleSet::problems($answer, true, !$rules->multiple) as $problem) {
                    $problems[] = $label.' : '.$problem;
                }
            }
            if (!$question->hasCorrectAnswer()) {
                continue; // l'éditeur le signale déjà
            }
            try {
                $max = round((new QuestionScorer())->max($rules), 4);
            } catch (RuleException $e) {
                $problems[] = $label.' : '.$e->getMessage();
                continue;
            }
            if (abs($max - $question->getPoints()) > 1e-6) {
                $problems[] = \sprintf('%s : %s d\'après son barème, %s dans le sujet.', $label, self::points($max), self::points($question->getPoints()));
            }
        }

        return array_values(array_unique($problems));
    }

    private static function points(float $points): string
    {
        $text = str_replace('.', ',', ScoringStrategies::number($points));

        return $text.' point'.(abs($points) > 1 ? 's' : '');
    }
}
