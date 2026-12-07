<?php

declare(strict_types=1);

namespace App\Exam;

/** Image refusée à l'envoi ; le message s'adresse à l'enseignant. */
final class InvalidImageException extends \RuntimeException
{
}
