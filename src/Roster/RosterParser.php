<?php

declare(strict_types=1);

namespace App\Roster;

use App\Entity\ExamSettings;

/**
 * Lit une liste d'élèves exportée d'un tableur ou d'un logiciel de vie scolaire (CSV, ou cellules collées).
 *
 * Le séparateur (point-virgule, virgule, tabulation) et l'encodage (UTF-8 ou Windows-1252) sont devinés.
 * Les colonnes sont reconnues par leur en-tête (« Numéro », « Nom », « Prénom », « Élève »…) ou,
 * sans en-tête, par leur contenu : une colonne de chiffres est le numéro, les autres le nom puis le prénom.
 */
final class RosterParser
{
    public const int MAX_STUDENTS = 2000;

    /** En-têtes reconnus, après normalisation (minuscules, sans accents ni ponctuation). */
    private const array HEADERS = [
        'number' => ['numero', 'num', 'no', 'n', 'numero etudiant', 'n etudiant', 'no etudiant', 'num etudiant', 'numero eleve', 'n eleve', 'numero d etudiant', 'identifiant', 'id', 'matricule', 'code', 'numero de copie', 'student number', 'student id'],
        'lastName' => ['nom', 'nom de famille', 'nom d usage', 'last name', 'lastname', 'surname', 'family name'],
        'firstName' => ['prenom', 'prenoms', 'first name', 'firstname', 'given name'],
        'fullName' => ['eleve', 'eleves', 'etudiant', 'etudiants', 'nom prenom', 'nom et prenom', 'nom complet', 'identite', 'name', 'student'],
    ];

    public function parse(string $text): Roster
    {
        $lines = $this->lines($text);
        if ([] === $lines) {
            return new Roster([], [], false, ['Le fichier ne contient aucune ligne.'], []);
        }

        $separator = $this->separator(\array_slice($lines, 0, 5));
        $rows = [];
        foreach ($lines as $number => $line) {
            $cells = array_map(static fn (?string $c): string => trim((string) $c), str_getcsv($line, $separator, '"', ''));
            if ('' !== implode('', $cells)) {
                $rows[$number] = $cells;
            }
        }

        if ([] === $rows) {
            return new Roster([], [], false, ['Le fichier ne contient aucune ligne.'], []);
        }

        $firstKey = array_key_first($rows);
        $first = $rows[$firstKey];
        $columns = $this->columnsFromHeader($first);
        $hasHeader = [] !== $columns;
        if ($hasHeader) {
            unset($rows[$firstKey]);
        } else {
            $columns = $this->columnsFromContent($rows);
        }

        $roles = array_flip(array_map(static fn (RosterColumn $c): string => $c->value, $columns));
        if (!isset($roles['lastName']) && !isset($roles['fullName'])) {
            return new Roster([], $columns, $hasHeader, ['Aucune colonne de noms reconnue. Ajoutez une première ligne d\'en-têtes : Numéro, Nom, Prénom.'], []);
        }

        return $this->students($rows, $columns, $hasHeader);
    }

    /**
     * @param array<int, list<string>> $rows
     * @param array<int, RosterColumn> $columns
     */
    private function students(array $rows, array $columns, bool $hasHeader): Roster
    {
        $students = [];
        $errors = [];
        $seen = [];
        foreach ($rows as $index => $cells) {
            $line = $index + 1;
            $number = null;
            $lastName = '';
            $firstName = '';
            foreach ($columns as $position => $column) {
                $value = $cells[$position] ?? '';
                match ($column) {
                    RosterColumn::Number => $number = preg_replace('/\s+/u', '', $value),
                    RosterColumn::LastName => $lastName = $value,
                    RosterColumn::FirstName => $firstName = $value,
                    RosterColumn::FullName => [$lastName, $firstName] = $this->splitFullName($value),
                };
            }
            $number = '' === $number ? null : $number;

            if ('' === $lastName && '' === $firstName) {
                $errors[] = \sprintf('Ligne %d : le nom manque.', $line);
                continue;
            }
            if (null !== $number && 1 !== preg_match('/^\d{'.ExamSettings::MIN_ID_DIGITS.','.ExamSettings::MAX_ID_DIGITS.'}$/', $number)) {
                $errors[] = \sprintf('Ligne %d : le numéro « %s » de %s doit compter de %d à %d chiffres.', $line, $number, trim($firstName.' '.$lastName), ExamSettings::MIN_ID_DIGITS, ExamSettings::MAX_ID_DIGITS);
            } elseif (null !== $number && isset($seen[$number])) {
                $errors[] = \sprintf('Ligne %d : le numéro %s est déjà celui de la ligne %d.', $line, $number, $seen[$number]);
            } elseif (null !== $number) {
                $seen[$number] = $line;
            }

            $students[] = ['line' => $line, 'number' => $number, 'lastName' => mb_substr($lastName, 0, 100), 'firstName' => mb_substr($firstName, 0, 100)];
        }

        if ([] === $students && [] === $errors) {
            $errors[] = 'Aucun élève trouvé sous la ligne d\'en-têtes.';
        }
        if (\count($students) > self::MAX_STUDENTS) {
            $errors[] = \sprintf('La liste compte %d élèves : %d au plus par liste.', \count($students), self::MAX_STUDENTS);
        }

        $warnings = [];
        $lengths = array_unique(array_map('strlen', array_keys($seen)));
        sort($lengths);
        if (\count($lengths) > 1) {
            $warnings[] = \sprintf('Les numéros n\'ont pas tous le même nombre de chiffres (%s) : une copie n\'en imprime qu\'un.', implode(', ', $lengths));
        }
        if (!\in_array(RosterColumn::Number, $columns, true)) {
            $warnings[] = 'Aucune colonne de numéros : les copies seront rattachées aux élèves à la main.';
        } else {
            $missing = \count(array_filter($students, static fn (array $s): bool => null === $s['number']));
            if ($missing > 0) {
                $warnings[] = 1 === $missing
                    ? 'Un élève n\'a pas de numéro : sa copie sera rattachée à la main.'
                    : \sprintf('%d élèves n\'ont pas de numéro : leurs copies seront rattachées à la main.', $missing);
            }
        }

        return new Roster($students, $columns, $hasHeader, $errors, $warnings);
    }

    /** Le texte en UTF-8, sans marque d'ordre des octets ; un export Windows (Excel) est converti depuis Windows-1252. */
    public static function utf8(string $text): string
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /** @return list<string> */
    private function lines(string $text): array
    {
        return preg_split('/\r\n|\r|\n/', rtrim(self::utf8($text))) ?: [];
    }

    /** @param list<string> $lines */
    private function separator(array $lines): string
    {
        $best = ';';
        $bestCount = 0;
        foreach (["\t", ';', ','] as $candidate) {
            $count = min(array_map(static fn (string $l): int => substr_count($l, $candidate), $lines));
            if ($count > $bestCount) {
                [$best, $bestCount] = [$candidate, $count];
            }
        }

        return $best;
    }

    /**
     * @param list<string> $cells
     *
     * @return array<int, RosterColumn>
     */
    private function columnsFromHeader(array $cells): array
    {
        $columns = [];
        foreach ($cells as $position => $cell) {
            $normalized = $this->normalize($cell);
            foreach (self::HEADERS as $role => $headers) {
                $column = RosterColumn::from($role);
                if (\in_array($normalized, $headers, true) && !\in_array($column, $columns, true)) {
                    $columns[$position] = $column;
                    break;
                }
            }
        }

        // Un « Nom » seul, sans prénom, contient en général le nom complet
        $roles = array_values($columns);
        if (\in_array(RosterColumn::LastName, $roles, true) && !\in_array(RosterColumn::FirstName, $roles, true) && !\in_array(RosterColumn::FullName, $roles, true)) {
            $columns[array_search(RosterColumn::LastName, $columns, true)] = RosterColumn::FullName;
        }

        return $columns;
    }

    /**
     * Sans en-tête : la colonne qui ne contient que des chiffres est le numéro ; les deux premières autres, le nom puis le prénom.
     *
     * @param array<int, list<string>> $rows
     *
     * @return array<int, RosterColumn>
     */
    private function columnsFromContent(array $rows): array
    {
        $width = max(array_map('count', $rows));
        $columns = [];
        $names = [];
        for ($position = 0; $position < $width; ++$position) {
            $values = array_filter(array_map(static fn (array $cells): string => $cells[$position] ?? '', $rows), static fn (string $v): bool => '' !== $v);
            if ([] === $values) {
                continue;
            }
            $digits = array_filter($values, static fn (string $v): bool => 1 === preg_match('/^[\d\s]+$/', $v));
            if (\count($digits) === \count($values) && !\in_array(RosterColumn::Number, $columns, true)) {
                $columns[$position] = RosterColumn::Number;
            } elseif (\count($names) < 2 && [] === $digits) {
                $names[] = $position;
            }
        }

        if (1 === \count($names)) {
            $columns[$names[0]] = RosterColumn::FullName;
        } elseif (2 === \count($names)) {
            $columns[$names[0]] = RosterColumn::LastName;
            $columns[$names[1]] = RosterColumn::FirstName;
        }
        ksort($columns);

        return $columns;
    }

    /**
     * « DUPONT Marie », « DE LA FONTAINE Jean-Pierre » ou « Dupont, Marie » : le nom, puis le prénom.
     * Sans majuscules pour distinguer le nom, le premier mot est le nom.
     *
     * @return array{string, string}
     */
    private function splitFullName(string $value): array
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if (str_contains($value, ',')) {
            [$last, $first] = array_map('trim', explode(',', $value, 2));

            return [$last, $first];
        }

        $words = explode(' ', $value);
        $last = [];
        foreach ($words as $word) {
            if (mb_strlen($word) > 1 && $word === mb_strtoupper($word) && 1 === preg_match('/\p{L}/u', $word)) {
                $last[] = $word;
            } else {
                break;
            }
        }
        if ([] === $last || \count($last) === \count($words)) {
            $last = [array_shift($words)];
        } else {
            $words = \array_slice($words, \count($last));
        }

        return [implode(' ', $last), implode(' ', $words)];
    }

    private function normalize(string $header): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $header);
        $ascii = false === $ascii ? mb_strtolower($header) : $ascii;

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '');
    }
}
