<?php

declare(strict_types=1);

namespace App\Grading;

/**
 * Notes au format CSV : une ligne par élève, points par question, total, note et remarque
 * (copie incomplète, dont la note est peut-être trop basse).
 * Point-virgule et virgule décimale, comme l'attend un tableur réglé en français.
 */
final class GradesCsv
{
    public static function of(GradeSheet $sheet, bool $identificationDone): string
    {
        $number = static fn (float $value): string => str_replace('.', ',', (string) round($value, 2));
        $lines = [];
        $header = ['Nom', 'Prénom', 'Numéro', 'Copie'];
        foreach ($sheet->maxByQuestion as $i => $max) {
            $header[] = $sheet->isExcluded($i) ? \sprintf('Q%d (non comptée)', $i + 1) : \sprintf('Q%d (/%s)', $i + 1, $number($max));
        }
        $header[] = 'Total (/'.$number($sheet->maxPoints).')';
        $header[] = 'Note (/'.$number($sheet->scale).')';
        $header[] = 'Remarque';
        $lines[] = $header;

        foreach ($sheet->rows as $row) {
            $line = [$row->student->getLastName(), $row->student->getFirstName(), $row->student->getNumber() ?? '', $row->copy ?? ''];
            if ($row->isAbsent()) {
                $label = $row->absenceLabel($identificationDone);
                $line = [...$line, ...array_fill(0, \count($sheet->questions), ''), '', $label, ''];
            } else {
                foreach ($row->scores as $i => $score) {
                    $line[] = $sheet->isExcluded($i) ? '' : $number($score->points);
                }
                $line[] = $number($row->total);
                $line[] = $number((float) $row->grade);
                $line[] = $row->incompleteLabel() ?? '';
            }
            $lines[] = $line;
        }

        $stream = fopen('php://temp', 'r+');
        \assert(false !== $stream);
        foreach ($lines as $line) {
            fputcsv($stream, array_map(static fn (string|int $cell): string => self::safe((string) $cell), $line), ';', '"', '');
        }
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    /** Une cellule qui commence par =, +, - ou @ serait lue comme une formule par le tableur : on la neutralise. */
    private static function safe(string $cell): string
    {
        return '' !== $cell && \in_array($cell[0], ['=', '+', '-', '@'], true) && !is_numeric(str_replace(',', '.', $cell)) ? "'".$cell : $cell;
    }
}
