<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class FormatExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('fr_number', $this->frNumber(...)),
            new TwigFilter('fr_date', $this->frDate(...)),
        ];
    }

    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** 2026-12-01 → « 1er décembre 2026 » ; null → texte de repli. */
    public function frDate(?\DateTimeInterface $date, string $empty = 'date à fixer'): string
    {
        if (null === $date) {
            return $empty;
        }
        $day = (int) $date->format('j');

        return \sprintf('%s %s %s', 1 === $day ? '1er' : $day, self::MONTHS[(int) $date->format('n') - 1], $date->format('Y'));
    }

    /** 13.25 → « 13,25 », 12.0 → « 12 », 7.5 → « 7,5 ». */
    public function frNumber(float|int $value, int $maxDecimals = 2): string
    {
        $formatted = number_format((float) $value, $maxDecimals, ',', "\u{202F}");

        return str_contains($formatted, ',') ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
    }
}
