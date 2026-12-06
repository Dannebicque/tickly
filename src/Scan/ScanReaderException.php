<?php

declare(strict_types=1);

namespace App\Scan;

/**
 * La lecture n'a pas pu se faire. Le message s'affiche tel quel à l'enseignant.
 */
final class ScanReaderException extends \RuntimeException
{
    /** Le fichier lui-même est en cause : inutile de réessayer. */
    public static function unreadable(string $message): self
    {
        return new self($message, 1);
    }

    /** Le service de lecture ne répond pas : un nouvel essai peut réussir. */
    public static function unavailable(string $detail, ?\Throwable $previous = null): self
    {
        return new self('Le service de lecture des scans ne répond pas. '.$detail, 2, $previous);
    }

    public function isFileProblem(): bool
    {
        return 1 === $this->getCode();
    }
}
