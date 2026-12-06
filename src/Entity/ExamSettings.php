<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exam\AnswerSheet;
use App\Exam\PaperTemplate;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réglages de mise en page d'une épreuve (écran « Mise en page et barème »).
 * Les valeurs par défaut conviennent à la plupart des épreuves.
 */
#[ORM\Embeddable]
class ExamSettings
{
    /** Chiffres du numéro d'élève sur la copie : de 4 à 12, comme les numéros de l'établissement. */
    public const int MIN_ID_DIGITS = 4;
    public const int MAX_ID_DIGITS = 12;
    public const int DEFAULT_ID_DIGITS = 8;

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

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => self::DEFAULT_ID_DIGITS])]
    #[Assert\Range(notInRangeMessage: 'Le numéro d\'élève compte de {{ min }} à {{ max }} chiffres.', min: self::MIN_ID_DIGITS, max: self::MAX_ID_DIGITS)]
    public int $idDigits = self::DEFAULT_ID_DIGITS;
}
