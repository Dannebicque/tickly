<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\FinalGrade;
use App\Exam\MultipleChoiceRule;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Barème d'une épreuve, d'après la logique d'Auto Multiple Choice,
 * présenté en phrases plutôt qu'en formules.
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

    #[ORM\Column(length: 20, enumType: FinalGrade::class, options: ['default' => '20-quarter'])]
    public FinalGrade $finalGrade = FinalGrade::OutOf20Quarter;
}
