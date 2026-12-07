<?php

declare(strict_types=1);

namespace App\Grading\Rules;

/**
 * Barème illisible ou impossible à calculer. Le message est en français, prêt à montrer à l'enseignant.
 */
final class RuleException extends \RuntimeException
{
    /** @var list<string> */
    public readonly array $problems;

    /**
     * @param list<string> $problems un message par problème ; vide : le message seul
     */
    public function __construct(string $message, array $problems = [])
    {
        parent::__construct($message);
        $this->problems = [] === $problems ? [$message] : $problems;
    }

    /**
     * @param list<string> $problems
     */
    public static function fromProblems(array $problems): self
    {
        return new self(implode(' ', $problems), $problems);
    }
}
