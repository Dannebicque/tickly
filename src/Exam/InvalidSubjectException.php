<?php

declare(strict_types=1);

namespace App\Exam;

/** Sujet reçu illisible ou hors limites ; le message s'affiche tel quel à l'enseignant. */
final class InvalidSubjectException extends \InvalidArgumentException
{
}
