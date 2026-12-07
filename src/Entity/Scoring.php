<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\FinalGrade;
use App\Exam\MarkRounding;
use App\Exam\MultipleChoiceRule;
use App\Validator\AmcStrategy;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Barème d'une épreuve, d'après la logique d'Auto Multiple Choice : des règles en phrases
 * (traduites en barème AMC par App\Grading\ScoringStrategies), complétées au besoin par la syntaxe d'AMC.
 */
#[ORM\Embeddable]
class Scoring
{
    #[ORM\Column(length: 20, enumType: MultipleChoiceRule::class, options: ['default' => 'proportional'])]
    public MultipleChoiceRule $multipleRule = MultipleChoiceRule::Proportional;

    /** Points retirés pour une réponse fausse à une question à choix unique (0, 0,25 ou 0,5). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(notInRangeMessage: 'La pénalité doit être comprise entre {{ min }} et {{ max }} point.', min: 0, max: 1)]
    public float $singleWrongPenalty = 0.0;

    /**
     * Barème AMC ajouté pour toutes les questions à réponse unique (DefaultScoringS d'AMC) : il complète
     * ou remplace la règle ci-dessus (« m=-1,e=-1,v=0 »). Vide : la règle seule.
     */
    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    #[AmcStrategy]
    #[Assert\Length(max: 500, maxMessage: 'Un barème compte au plus {{ limit }} caractères.')]
    public string $singleStrategy = '';

    /** Barème AMC ajouté pour toutes les questions à plusieurs réponses (DefaultScoringM d'AMC). */
    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    #[AmcStrategy]
    #[Assert\Length(max: 500, maxMessage: 'Un barème compte au plus {{ limit }} caractères.')]
    public string $multipleStrategy = '';

    #[ORM\Column(length: 20, enumType: FinalGrade::class, options: ['default' => '20-quarter'])]
    public FinalGrade $finalGrade = FinalGrade::OutOf20Quarter;

    // Note finale réglée en détail (FinalGrade::Detailed), avec les réglages d'AMC-note

    /** Note maximale (note_max) ; 0 : la note est le total des points. */
    #[ORM\Column(options: ['default' => 20])]
    #[Assert\Range(notInRangeMessage: 'La note maximale doit être comprise entre {{ min }} et {{ max }}.', min: 0, max: 1000)]
    public float $markMax = 20.0;

    /** Grain de l'arrondi (note_grain) : 0,25 pour arrondir au quart de point. */
    #[ORM\Column(options: ['default' => 0.25])]
    #[Assert\Range(notInRangeMessage: 'Le grain doit être compris entre {{ min }} et {{ max }}.', min: 0.001, max: 100)]
    public float $markStep = 0.25;

    #[ORM\Column(length: 1, enumType: MarkRounding::class, options: ['default' => 'n'])]
    public MarkRounding $markRounding = MarkRounding::Nearest;

    /** La note ne dépasse pas la note maximale (note_max_plafond). */
    #[ORM\Column(options: ['default' => true])]
    public bool $markCeiling = true;

    /** Note minimale (note_min) ; null : pas de plancher. */
    #[ORM\Column(nullable: true, options: ['default' => 0])]
    public ?float $markFloor = 0.0;

    /** Note d'une copie à 0 point (note_null). */
    #[ORM\Column(options: ['default' => 0])]
    public float $markNull = 0.0;

    /** Total de points qui suffit pour la note maximale (SUF) ; null : le total du sujet. */
    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'Le total qui donne la note maximale doit être positif.')]
    public ?float $markSufficient = null;

    /** Nombre de questions laissées sans réponse retirées du calcul (allowempty). */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    #[Assert\Range(notInRangeMessage: 'Indiquez entre {{ min }} et {{ max }} questions.', min: 0, max: 100)]
    public int $markAllowEmpty = 0;
}
