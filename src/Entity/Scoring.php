<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\FinalGrade;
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
}
