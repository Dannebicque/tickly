<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\AnswerSheet;
use App\Exam\PaperTemplate;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réglages de mise en page d'une épreuve (écran « Mise en page et barème »).
 * Les valeurs par défaut conviennent à la plupart des épreuves.
 */
#[ORM\Embeddable]
class ExamSettings
{
    #[ORM\Column(options: ['default' => true])]
    public bool $shuffleQuestions = true;

    #[ORM\Column(options: ['default' => true])]
    public bool $shuffleAnswers = true;

    #[ORM\Column(length: 20, enumType: AnswerSheet::class, options: ['default' => 'separate'])]
    public AnswerSheet $answerSheet = AnswerSheet::Separate;

    #[ORM\Column(length: 20, enumType: PaperTemplate::class, options: ['default' => 'standard'])]
    public PaperTemplate $template = PaperTemplate::Standard;

    #[ORM\Column(options: ['default' => true])]
    public bool $showPoints = true;

    /** Nombre de copies à imprimer, choisi librement ; null : valeur par défaut (CopyBuilder::DEFAULT_COPIES). */
    #[ORM\Column(nullable: true)]
    #[Assert\Range(notInRangeMessage: 'Le nombre de copies doit être compris entre {{ min }} et {{ max }}.', min: 1, max: 2000)]
    public ?int $copies = null;
}
