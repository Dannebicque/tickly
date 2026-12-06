<?php

declare(strict_types=1);

namespace App\Roster;

/**
 * Résultat de la lecture d'un fichier d'élèves : les élèves reconnus et ce qui empêche l'import.
 */
final readonly class Roster
{
    /**
     * @param list<array{line: int, number: ?string, lastName: string, firstName: string}> $students
     * @param array<int, RosterColumn>                                                     $columns  rôle de chaque colonne reconnue, par position
     * @param list<string>                                                                 $errors   problèmes qui empêchent l'import
     * @param list<string>                                                                 $warnings remarques qui ne l'empêchent pas
     */
    public function __construct(
        public array $students,
        public array $columns,
        public bool $hasHeader,
        public array $errors,
        public array $warnings,
    ) {
    }

    public function isValid(): bool
    {
        return [] === $this->errors && [] !== $this->students;
    }

    public function withoutNumberCount(): int
    {
        return \count(array_filter($this->students, static fn (array $s): bool => null === $s['number']));
    }
}
