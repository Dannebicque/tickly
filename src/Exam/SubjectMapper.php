<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Answer;
use App\Entity\Appendix;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;

/**
 * Passe du sujet en base au modèle JSON de l'éditeur (assets/vue/lib/subject.js), et inversement.
 *
 *   { k: 'sec', t, x?, ss?, sm?, o? }     section ; x : consigne sous le titre ; ss, sm : barèmes détaillés
 *                                         (réponse unique, plusieurs réponses) ; o : questions dans l'ordre du sujet, sans mélange
 *   { k: 'grp', t, x }                    texte commun
 *   { k: 'q', ty, p, e, a, g, l, s?, o? } question ; a = [{ t, ok, s? }] ; s : barème détaillé ; o : réponses dans l'ordre
 *   { k: 'ann', id, t, x }                annexe, imprimée à la fin de la copie ; id : clé des renvois [annexe:id]
 *
 * Le sujet reçu remplace le sujet en base en entier : c'est ce que fait l'éditeur à chaque enregistrement.
 *
 * La consigne de section, les barèmes détaillés et l'ordre fixe (o) n'apparaissent que s'ils sont remplis.
 *
 * @phpstan-type AnswerData array{t: string, ok: bool, s?: string}
 * @phpstan-type QuestionData array{k: 'q', ty: 'u'|'m'|'o', p: float, e: string, g: bool, a: list<AnswerData>, l?: int, lh?: float, d?: bool, s?: string, o?: true}
 * @phpstan-type SectionData array{k: 'sec', t: string, x?: string, ss?: string, sm?: string, o?: true}
 * @phpstan-type ItemData SectionData|array{k: 'grp', t: string, x: string}|QuestionData|array{k: 'ann', id: string, t: string, x: string}
 */
final class SubjectMapper
{
    public const MAX_ITEMS = 500;
    /** Une lettre par réponse (A à Z) : seule limite, la copie et la lecture des scans tiennent au-delà de 10. */
    public const MAX_ANSWERS = 26;
    public const MAX_TEXT = 20000;
    public const MAX_POINTS = 100;
    public const MAX_LINES = AnswerLines::MAX_COUNT;
    public const MAX_SCORING = 500;

    /** @return list<ItemData> */
    public function toArray(Exam $exam): array
    {
        $items = [];
        foreach ($exam->getItems() as $item) {
            $items[] = match (true) {
                $item instanceof Section => $this->sectionToArray($item),
                $item instanceof SharedText => ['k' => 'grp', 't' => $item->getHeading(), 'x' => $item->getBody()],
                $item instanceof Question => $this->questionToArray($item),
                $item instanceof Appendix => ['k' => 'ann', 'id' => $item->getKey(), 't' => $item->getTitle(), 'x' => $item->getBody()],
                default => throw new \LogicException(\sprintf('Élément de sujet inconnu : %s', $item::class)),
            };
        }

        return $items;
    }

    /**
     * Version d'un sujet : l'empreinte de son contenu. L'éditeur renvoie celle qu'il a chargée, pour ne pas
     * écraser un sujet modifié entre-temps dans un autre onglet ou sur un autre appareil.
     *
     * @param list<array<string, mixed>> $items sujet au format toArray()
     */
    public static function version(array $items): string
    {
        return sha1(json_encode($items, \JSON_THROW_ON_ERROR));
    }

    /**
     * Remplace le sujet de l'épreuve par les éléments reçus.
     *
     * @param mixed $items liste décodée du JSON de l'éditeur
     *
     * @throws InvalidSubjectException
     */
    public function replace(Exam $exam, mixed $items): void
    {
        if (!\is_array($items) || !array_is_list($items)) {
            throw new InvalidSubjectException('Le sujet reçu est illisible.');
        }
        if (\count($items) > self::MAX_ITEMS) {
            throw new InvalidSubjectException(\sprintf('Un sujet compte au plus %d éléments.', self::MAX_ITEMS));
        }

        $built = [];
        $previous = null;
        $keys = [];
        foreach ($items as $i => $raw) {
            $built[] = $previous = $this->build($raw, $i + 1, $previous);
            if ($previous instanceof Appendix) {
                if (isset($keys[$previous->getKey()])) {
                    throw new InvalidSubjectException(\sprintf('Deux annexes ont la même clé « %s » : changez l\'une d\'elles.', $previous->getKey()));
                }
                $keys[$previous->getKey()] = true;
            }
        }

        $exam->clearItems();
        foreach ($built as $item) {
            $exam->addItem($item);
        }
    }

    /**
     * Tous les éléments refusés d'un sujet, au lieu du premier seulement : pour situer chaque
     * erreur d'un fichier importé. Message sans le préfixe « Élément N : ».
     *
     * @param list<mixed> $items
     *
     * @return array<int, string> message par position (à partir de 1)
     */
    public function problems(array $items): array
    {
        $problems = [];
        $previous = null;
        foreach ($items as $i => $raw) {
            try {
                $previous = $this->build($raw, $i + 1, $previous);
            } catch (InvalidSubjectException $e) {
                $problems[$i + 1] = (string) preg_replace('/^Élément \d+ : /u', '', $e->getMessage());
                $previous = null;
            }
        }

        return $problems;
    }

    /** @return SectionData */
    private function sectionToArray(Section $section): array
    {
        $data = ['k' => 'sec', 't' => $section->getTitle()];
        if ('' !== $section->getIntro()) {
            $data['x'] = $section->getIntro();
        }
        if ('' !== $section->getScoringSingle()) {
            $data['ss'] = $section->getScoringSingle();
        }
        if ('' !== $section->getScoringMultiple()) {
            $data['sm'] = $section->getScoringMultiple();
        }
        if ($section->hasQuestionsInOrder()) {
            $data['o'] = true;
        }

        return $data;
    }

    /** @return QuestionData */
    private function questionToArray(Question $question): array
    {
        $data = [
            'k' => 'q',
            'ty' => $question->getType()->value,
            'p' => $question->getPoints(),
            'e' => $question->getStatement(),
            'g' => $question->isGrouped(),
            'a' => array_values($question->getAnswers()->map(static fn (Answer $a): array => ['t' => $a->getText(), 'ok' => $a->isCorrect()] + ('' === $a->getScoring() ? [] : ['s' => $a->getScoring()]))->toArray()),
        ];
        if ('' !== $question->getScoring()) {
            $data['s'] = $question->getScoring();
        }
        if ($question->hasAnswersInOrder() && QuestionType::Open !== $question->getType()) {
            $data['o'] = true;
        }
        if (QuestionType::Open === $question->getType()) {
            $data['l'] = $question->getLines() ?? AnswerLines::DEFAULT_COUNT;
            // Hauteur et pointillés seulement s'ils ont été choisis : sinon, valeurs par défaut de la copie
            if (null !== $question->getLineHeight()) {
                $data['lh'] = $question->getLineHeight();
            }
            if (null !== $question->getDottedLines()) {
                $data['d'] = $question->getDottedLines();
            }
        }

        return $data;
    }

    private function build(mixed $raw, int $position, Section|SharedText|Question|Appendix|null $previous): Section|SharedText|Question|Appendix
    {
        if (!\is_array($raw)) {
            throw new InvalidSubjectException(\sprintf('Élément %d illisible.', $position));
        }

        return match ($raw['k'] ?? null) {
            'sec' => (new Section($this->text($raw, 't', $position)))
                ->setIntro($this->text($raw, 'x', $position))
                ->setScoring($this->scoring($raw, 'ss', $position), $this->scoring($raw, 'sm', $position))
                ->setQuestionsInOrder(true === ($raw['o'] ?? false)),
            'grp' => new SharedText($this->text($raw, 't', $position), $this->text($raw, 'x', $position)),
            'q' => $this->buildQuestion($raw, $position, $previous),
            'ann' => new Appendix($this->appendixKey($raw, $position), $this->text($raw, 't', $position), $this->text($raw, 'x', $position)),
            default => throw new InvalidSubjectException(\sprintf('Élément %d : type inconnu.', $position)),
        };
    }

    /** @param array<mixed> $raw */
    private function buildQuestion(array $raw, int $position, Section|SharedText|Question|Appendix|null $previous): Question
    {
        $type = QuestionType::tryFrom(\is_string($raw['ty'] ?? null) ? $raw['ty'] : '')
            ?? throw new InvalidSubjectException(\sprintf('Élément %d : type de question inconnu.', $position));

        // Champ vidé en cours de saisie : 0 point plutôt qu'un refus
        $points = '' === ($raw['p'] ?? 1) ? 0 : $raw['p'] ?? 1;
        if (\is_string($points) && is_numeric(str_replace(',', '.', $points))) {
            $points = (float) str_replace(',', '.', $points);
        }
        if ((!\is_int($points) && !\is_float($points)) || $points < 0 || $points > self::MAX_POINTS) {
            throw new InvalidSubjectException(\sprintf('Élément %d : les points doivent être compris entre 0 et %d.', $position, self::MAX_POINTS));
        }

        // Comme normalize() côté éditeur : une question rattachée suit un texte commun ou une autre question rattachée.
        $grouped = true === ($raw['g'] ?? false)
            && ($previous instanceof SharedText || ($previous instanceof Question && $previous->isGrouped()));

        $question = (new Question($type, $this->text($raw, 'e', $position), (float) $points))->setGrouped($grouped)->setScoring($this->scoring($raw, 's', $position));

        if (QuestionType::Open === $type) {
            $lines = '' === ($raw['l'] ?? 5) ? 5 : $raw['l'] ?? 5;
            if (!\is_int($lines) || $lines < 1 || $lines > self::MAX_LINES) {
                throw new InvalidSubjectException(\sprintf('Élément %d : le nombre de lignes doit être compris entre 1 et %d.', $position, self::MAX_LINES));
            }
            // Hauteur de ligne en millimètres ; champ vidé : valeur par défaut
            $height = $raw['lh'] ?? null;
            if ('' === $height) {
                $height = null;
            }
            if (null !== $height && ((!\is_int($height) && !\is_float($height)) || $height < AnswerLines::MIN_HEIGHT || $height > AnswerLines::MAX_HEIGHT)) {
                throw new InvalidSubjectException(\sprintf('Élément %d : la hauteur d\'une ligne doit être comprise entre %s et %s mm.', $position, AnswerLines::MIN_HEIGHT, AnswerLines::MAX_HEIGHT));
            }
            $dots = $raw['d'] ?? null;
            if (null !== $dots && !\is_bool($dots)) {
                throw new InvalidSubjectException(\sprintf('Élément %d : choix des pointillés illisible.', $position));
            }

            return $question->setLines($lines)->setLineHeight(null === $height ? null : (float) $height)->setDottedLines($dots);
        }
        $question->setAnswersInOrder(true === ($raw['o'] ?? false));

        $answers = $raw['a'] ?? [];
        if (!\is_array($answers) || !array_is_list($answers)) {
            throw new InvalidSubjectException(\sprintf('Élément %d : réponses illisibles.', $position));
        }
        if (\count($answers) > self::MAX_ANSWERS) {
            throw new InvalidSubjectException(\sprintf('Élément %d : une question compte au plus %d réponses, de A à Z (%d ici). Retirez des réponses ou partagez la question en deux.', $position, self::MAX_ANSWERS, \count($answers)));
        }
        $correctSeen = false;
        foreach ($answers as $answer) {
            if (!\is_array($answer)) {
                throw new InvalidSubjectException(\sprintf('Élément %d : réponse illisible.', $position));
            }
            $correct = true === ($answer['ok'] ?? false);
            // Une seule bonne réponse pour une question à choix unique : la première l'emporte.
            if (QuestionType::Single === $type && $correct && $correctSeen) {
                $correct = false;
            }
            $correctSeen = $correctSeen || $correct;
            $question->addAnswer((new Answer($this->text($answer, 't', $position), $correct))->setScoring($this->scoring($answer, 's', $position)));
        }

        return $question;
    }

    /**
     * Barème détaillé facultatif. Gardé même s'il est illisible, pour ne rien perdre de la saisie :
     * l'écran « Mise en page et barème » le signale, et le calcul met la question à 0 avec un signalement.
     *
     * @param array<mixed> $raw
     */
    private function scoring(array $raw, string $key, int $position): string
    {
        $value = $raw[$key] ?? '';
        if (!\is_string($value) || mb_strlen($value) > self::MAX_SCORING) {
            throw new InvalidSubjectException(\sprintf('Élément %d : un barème compte au plus %d caractères.', $position, self::MAX_SCORING));
        }

        return trim($value);
    }

    /** @param array<mixed> $raw */
    private function appendixKey(array $raw, int $position): string
    {
        $key = $raw['id'] ?? '';
        if (!\is_string($key) || 1 !== preg_match(Appendices::KEY_PATTERN, $key)) {
            throw new InvalidSubjectException(\sprintf('Élément %d : la clé d\'une annexe s\'écrit en minuscules, chiffres et tirets, %d caractères au plus.', $position, Appendix::MAX_KEY));
        }

        return $key;
    }

    /** @param array<mixed> $raw */
    private function text(array $raw, string $key, int $position): string
    {
        $value = $raw[$key] ?? '';
        if (!\is_string($value)) {
            throw new InvalidSubjectException(\sprintf('Élément %d : texte illisible.', $position));
        }
        if (mb_strlen($value) > self::MAX_TEXT) {
            throw new InvalidSubjectException(\sprintf('Élément %d : un texte compte au plus %d caractères.', $position, self::MAX_TEXT));
        }

        return $value;
    }
}
