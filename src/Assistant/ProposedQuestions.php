<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Entity\Exam;
use App\Exam\Appendices;
use App\Exam\RichText;
use App\Exam\SubjectMapper;
use App\Typst\LatexToTypst;

/**
 * Questions écrites par un assistant IA → éléments de sujet, contrôlés comme à l'import et un peu plus :
 * l'assistant peut corriger tout de suite, chaque refus lui est donc expliqué.
 */
final readonly class ProposedQuestions
{
    public const int MAX_QUESTIONS = 50;
    private const array TYPES = ['reponse_unique' => 'u', 'plusieurs_reponses' => 'm', 'redigee' => 'o'];

    public function __construct(private SubjectMapper $subjectMapper)
    {
    }

    /**
     * Schéma JSON d'une question, montré à l'assistant.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'enonce' => ['type' => 'string', 'description' => 'Énoncé. Mise en forme : **gras**, *italique*, `code`, bloc de code entre ``` sur ses propres lignes, formules LaTeX entre $…$. Pas d\'image.'],
                'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES), 'description' => 'reponse_unique : une seule réponse juste. plusieurs_reponses : une ou plusieurs réponses justes, l\'élève en est prévenu sur la copie. redigee : l\'élève écrit, l\'enseignant corrige à la main.'],
                'reponses' => [
                    'type' => 'array',
                    'description' => \sprintf('De 2 à %d réponses, sauf pour une question rédigée. Sans lettre ni numéro devant : Tickly les ajoute.', SubjectMapper::MAX_ANSWERS),
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'texte' => ['type' => 'string', 'description' => 'Même mise en forme que l\'énoncé.'],
                            'juste' => ['type' => 'boolean'],
                        ],
                        'required' => ['texte', 'juste'],
                        'additionalProperties' => false,
                    ],
                ],
                'points' => ['type' => 'number', 'minimum' => 0, 'maximum' => SubjectMapper::MAX_POINTS, 'description' => '1 par défaut.'],
                'reponses_dans_l_ordre' => ['type' => 'boolean', 'description' => 'Vrai pour ne pas mélanger les réponses d\'une copie à l\'autre (réponses « aucune des précédentes », valeurs croissantes).'],
                'lignes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => SubjectMapper::MAX_LINES, 'description' => 'Question rédigée : nombre de lignes pour répondre, 5 par défaut.'],
                'section' => ['type' => 'string', 'description' => 'Titre de la partie du sujet. Les questions qui se suivent avec le même titre vont dans la même partie.'],
                'texte_commun' => ['type' => 'string', 'description' => 'Document ou cas pratique commun à plusieurs questions qui se suivent : répétez le même texte pour chacune.'],
            ],
            'required' => ['enonce', 'type'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param array<mixed> $questions questions reçues, au format de schema()
     *
     * @return array{items: list<array<string, mixed>>, errors: list<string>}
     */
    public function read(Exam $exam, array $questions): array
    {
        if ([] === $questions || \count($questions) > self::MAX_QUESTIONS) {
            return ['items' => [], 'errors' => [\sprintf('Proposez de 1 à %d questions à la fois.', self::MAX_QUESTIONS)]];
        }

        $items = $errors = [];
        $section = $shared = '';
        $appendices = Appendices::letters($exam);
        /** @var array<int, int> $numbers numéro de la question d'où vient chaque élément */
        $numbers = [];
        foreach (array_values($questions) as $i => $question) {
            $number = $i + 1;
            if (!\is_array($question)) {
                $errors[] = \sprintf('Question %d : illisible.', $number);
                continue;
            }
            $newSection = (string) preg_replace('/\s+/u', ' ', self::text($question, 'section'));
            if ('' !== $newSection && $newSection !== $section) {
                $items[] = ['k' => 'sec', 't' => $newSection];
                $numbers[] = $number;
                [$section, $shared] = [$newSection, ''];
            }
            $newShared = self::text($question, 'texte_commun');
            if ('' !== $newShared && $newShared !== $shared) {
                $items[] = ['k' => 'grp', 't' => '', 'x' => $newShared];
                $numbers[] = $number;
            }
            $shared = $newShared;

            $item = $this->item($question, '' !== $newShared);
            foreach ([...self::problems($item), ...self::textProblems([$newSection, $newShared, $item['e'], ...array_column($item['a'], 't')], $appendices)] as $problem) {
                $errors[] = \sprintf('Question %d : %s', $number, $problem);
            }
            $items[] = $item;
            $numbers[] = $number;
        }

        // Mêmes limites que l'éditeur et l'import (longueurs, points, nombre de réponses)
        foreach ($this->subjectMapper->problems($items) as $position => $message) {
            $errors[] = \sprintf('Question %d : %s', $numbers[$position - 1], $message);
        }

        return ['items' => $items, 'errors' => $errors];
    }

    /**
     * @param array<mixed> $question
     *
     * @return array{k: 'q', ty: string, p: mixed, e: string, g: bool, a: list<array{t: string, ok: bool}>, l?: mixed, o?: true}
     */
    private function item(array $question, bool $grouped): array
    {
        $type = \is_string($question['type'] ?? null) ? self::TYPES[$question['type']] ?? '' : '';
        $item = [
            'k' => 'q',
            'ty' => $type,
            'p' => $question['points'] ?? 1,
            'e' => self::text($question, 'enonce'),
            'g' => $grouped,
            'a' => [],
        ];
        foreach (\is_array($question['reponses'] ?? null) ? $question['reponses'] : [] as $answer) {
            $item['a'][] = [
                't' => \is_array($answer) ? self::text($answer, 'texte') : '',
                'ok' => \is_array($answer) && true === ($answer['juste'] ?? null),
            ];
        }
        if ('o' === $type) {
            $item['l'] = $question['lignes'] ?? 5;
        } elseif (true === ($question['reponses_dans_l_ordre'] ?? false)) {
            $item['o'] = true;
        }

        return $item;
    }

    /**
     * @param array{ty: string, e: string, a: list<array{t: string, ok: bool}>, ...} $item
     *
     * @return list<string>
     */
    private static function problems(array $item): array
    {
        $problems = [];
        if ('' === $item['e']) {
            $problems[] = 'l\'énoncé est vide.';
        }
        $answers = $item['a'];
        if ('o' === $item['ty']) {
            if ([] !== $answers) {
                $problems[] = 'une question rédigée n\'a pas de réponses à cocher.';
            }

            return $problems;
        }
        if (\count($answers) < 2) {
            $problems[] = 'il faut au moins 2 réponses.';
        }
        $texts = array_column($answers, 't');
        if (\in_array('', $texts, true)) {
            $problems[] = 'une réponse est vide.';
        }
        if ([] !== array_filter($texts, static fn (string $t): bool => str_contains($t, "\n"))) {
            $problems[] = 'une réponse tient sur une seule ligne : mettez le code long dans l\'énoncé.';
        }
        if (\count(array_unique($texts)) < \count($texts)) {
            $problems[] = 'deux réponses sont identiques.';
        }
        $correct = \count(array_filter($answers, static fn (array $a): bool => $a['ok']));
        if ('u' === $item['ty'] && 1 !== $correct) {
            $problems[] = \sprintf('une question à réponse unique a exactement 1 réponse juste (%d ici).', $correct);
        } elseif ('m' === $item['ty'] && 0 === $correct) {
            $problems[] = 'aucune réponse n\'est juste.';
        }

        return $problems;
    }

    /**
     * Ce que la copie imprimée ne saurait pas rendre : images, annexes inconnues, commandes LaTeX non prises en charge.
     *
     * @param list<string>          $texts
     * @param array<string, string> $appendices lettre de chaque annexe de l'épreuve, par clé
     *
     * @return list<string>
     */
    private static function textProblems(array $texts, array $appendices): array
    {
        $problems = [];
        $latex = new LatexToTypst($appendices);
        foreach ($texts as $text) {
            foreach (RichText::tokens($text) as $token) {
                if (isset($token['t']) && 1 === preg_match('/!\[[^\]\n]*\]\([^)\n]*\)/', $token['t']) || isset($token['img'])) {
                    $problems[] = 'une image ne peut pas être proposée : décrivez à l\'enseignant celle qu\'il doit ajouter, dans « remarque ».';
                } elseif (isset($token['ref']) && !isset($appendices[$token['ref']])) {
                    $problems[] = \sprintf('l\'annexe « %s » n\'existe pas dans cette épreuve.', $token['ref']);
                }
            }
            $latex->segments($text);
        }
        foreach (array_unique($latex->unknownCommands()) as $command) {
            $problems[] = \sprintf('la commande LaTeX « %s » n\'est pas prise en charge : écrivez la formule autrement.', $command);
        }

        return array_values(array_unique($problems));
    }

    /** @param array<mixed> $data */
    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return \is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
    }
}
