<?php

declare(strict_types=1);

namespace App\Identification;

use App\Entity\Student;

/**
 * Rapprochement des copies scannées et des élèves d'une liste.
 *
 * Un numéro lu et porté par un seul élève l'identifie ; l'enseignant peut toujours choisir l'élève
 * d'une copie, ou l'écarter. Un élève désigné par plusieurs copies (sauf choix de l'enseignant) fait
 * un conflit ; les élèves sans copie au numéro proche (un ou deux chiffres de différence) sont proposés.
 */
final readonly class Identification
{
    /** Nombre de chiffres différents au-delà duquel un élève n'est plus proposé. */
    private const int MAX_DISTANCE = 2;

    /**
     * @param array<int, CopyIdentity> $copies      par numéro de copie, dans l'ordre
     * @param array<int, Student>      $withoutCopy élèves sans copie, par identifiant, dans l'ordre de la liste
     */
    public function __construct(
        public array $copies,
        public array $withoutCopy,
    ) {
    }

    /**
     * @param array<int, ?string> $reads       numéro lu, par numéro de copie
     * @param array<int, Student> $students    élèves de la liste, par identifiant
     * @param array<int, ?int>    $assignments choix de l'enseignant, par numéro de copie : identifiant de l'élève, ou null pour écarter la copie
     */
    public static function of(array $reads, array $students, array $assignments): self
    {
        ksort($reads);
        // Un choix qui désigne un élève retiré de la liste ne compte plus
        $assignments = array_filter($assignments, static fn (?int $id): bool => null === $id || isset($students[$id]));
        $byNumber = [];
        foreach ($students as $id => $student) {
            if (null !== $student->getNumber()) {
                $byNumber[$student->getNumber()] = $id;
            }
        }

        // Élève désigné par chaque copie, et nombre de copies qui le désignent
        $target = [];
        $claims = [];
        foreach ($reads as $copy => $read) {
            if (\array_key_exists($copy, $assignments)) {
                $id = $assignments[$copy];
                $target[$copy] = $id;
            } else {
                $target[$copy] = null !== $read ? ($byNumber[$read] ?? null) : null;
            }
            if (null !== $target[$copy]) {
                $claims[$target[$copy]] = ($claims[$target[$copy]] ?? 0) + 1;
            }
        }

        $withoutCopy = array_diff_key($students, $claims);
        $copies = [];
        foreach ($reads as $copy => $read) {
            $id = $target[$copy];
            $manual = \array_key_exists($copy, $assignments);
            $mode = match (true) {
                $manual && null === $id => IdentityMode::Ignored,
                $manual => IdentityMode::Manual,
                null === $read => IdentityMode::Missing,
                null === $id => IdentityMode::Unknown,
                $claims[$id] > 1 => IdentityMode::Conflict,
                default => IdentityMode::Auto,
            };
            $copies[$copy] = new CopyIdentity(
                $copy,
                $read,
                null === $id ? null : $students[$id],
                $mode,
                $mode->needsAction() ? self::suggestions($read, $withoutCopy) : [],
            );
        }

        return new self($copies, $withoutCopy);
    }

    public function pendingCount(): int
    {
        return \count(array_filter($this->copies, static fn (CopyIdentity $c): bool => $c->mode->needsAction()));
    }

    public function count(IdentityMode ...$modes): int
    {
        return \count(array_filter($this->copies, static fn (CopyIdentity $c): bool => \in_array($c->mode, $modes, true)));
    }

    /** Copie à laquelle l'élève est associé (sans conflit), ou null. */
    public function copyOf(int $studentId): ?int
    {
        foreach ($this->copies as $copy) {
            if (\in_array($copy->mode, [IdentityMode::Auto, IdentityMode::Manual], true) && $copy->student?->getId() === $studentId) {
                return $copy->copy;
            }
        }

        return null;
    }

    /**
     * @param array<int, Student> $candidates
     *
     * @return array<int, Student>
     */
    private static function suggestions(?string $read, array $candidates): array
    {
        if (null === $read) {
            return [];
        }
        $distances = [];
        foreach ($candidates as $id => $student) {
            $number = $student->getNumber();
            if (null !== $number && \strlen($number) === \strlen($read)) {
                $distance = \count(array_diff_assoc(str_split($number), str_split($read)));
                if ($distance <= self::MAX_DISTANCE) {
                    $distances[$id] = $distance;
                }
            }
        }
        asort($distances);

        return array_map(static fn (int $id): Student => $candidates[$id], array_combine(array_keys($distances), array_keys($distances)));
    }
}
