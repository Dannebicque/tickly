<?php

declare(strict_types=1);

namespace App\Exam;

/**
 * Type d'une question. La valeur est le code court du modèle JSON du sujet
 * (assets/vue/lib/subject.js) : « u », « m » ou « o ».
 */
enum QuestionType: string
{
    case Single = 'u';
    case Multiple = 'm';
    case Open = 'o';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Une réponse',
            self::Multiple => 'Plusieurs réponses',
            self::Open => 'Réponse rédigée',
        };
    }

    /** Une question rédigée n'a pas de réponses à cocher. */
    public function hasAnswers(): bool
    {
        return self::Open !== $this;
    }
}
