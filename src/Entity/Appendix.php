<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Annexe du sujet (document, tableau, programme…) imprimée à la fin de chaque copie, sur une page à part.
 * Les annexes sont lettrées A, B, C… dans l'ordre du sujet ; une question y renvoie par
 * [annexe:clé] (App\Exam\RichText), imprimé « annexe A ».
 */
#[ORM\Entity]
class Appendix extends SubjectItem
{
    public const int MAX_KEY = 40;

    // Les colonnes sont nullables : la table est partagée avec les autres éléments.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $appendixTitle = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $appendixBody = null;

    #[ORM\Column(length: self::MAX_KEY, nullable: true)]
    private ?string $appendixKey = null;

    public function __construct(string $key, string $title = '', string $body = '')
    {
        $this->appendixKey = $key;
        $this->appendixTitle = $title;
        $this->appendixBody = $body;
    }

    public function getKey(): string
    {
        return (string) $this->appendixKey;
    }

    public function getTitle(): string
    {
        return (string) $this->appendixTitle;
    }

    public function getBody(): string
    {
        return (string) $this->appendixBody;
    }
}
