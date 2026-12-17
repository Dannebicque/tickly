<?php

declare(strict_types=1);

namespace App\Twig;

use App\Exam\RichText;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class FormatExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('fr_number', $this->frNumber(...)),
            new TwigFilter('fr_date', $this->frDate(...)),
            new TwigFilter('fr_month', $this->frMonth(...)),
            new TwigFilter('fr_bytes', $this->frBytes(...)),
            new TwigFilter('rich_text', $this->richText(...), ['is_safe' => ['html']]),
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

    /** 2026-12-01 → « décembre 2026 ». */
    public function frMonth(\DateTimeInterface $date): string
    {
        return self::MONTHS[(int) $date->format('n') - 1].' '.$date->format('Y');
    }

    /** 1536 → « 1,5 Ko », 2 147 483 648 → « 2 Go ». */
    public function frBytes(int $bytes): string
    {
        $units = ['octets', 'Ko', 'Mo', 'Go', 'To'];
        $value = (float) $bytes;
        $unit = 0;
        while ($value >= 1024 && $unit < \count($units) - 1) {
            $value /= 1024;
            ++$unit;
        }

        return $this->frNumber($value, 0 === $unit ? 0 : 1).' '.$units[$unit];
    }

    /** 13.25 → « 13,25 », 12.0 → « 12 », 7.5 → « 7,5 ». */
    public function frNumber(float|int $value, int $maxDecimals = 2): string
    {
        $formatted = number_format((float) $value, $maxDecimals, ',', "\u{202F}");

        return str_contains($formatted, ',') ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
    }

    /**
     * Texte du sujet en HTML simple, pour le relire hors de l'éditeur : gras, italique, code et sauts
     * de ligne ; les formules restent écrites ($…$), une image est remplacée par sa description.
     */
    public function richText(string $text): string
    {
        $escape = static fn (string $s): string => htmlspecialchars($s, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $html = '';
        foreach (RichText::tokens($text) as $token) {
            if (isset($token['t'])) {
                foreach (RichText::emphasis($token['t']) as [$part, $style]) {
                    $part = nl2br($escape($part), false);
                    $html .= match ($style) {
                        'b' => '<strong>'.$part.'</strong>',
                        'i' => '<em>'.$part.'</em>',
                        default => $part,
                    };
                }
            } elseif (isset($token['c'])) {
                $html .= $token['b'] ? '<pre class="rich-code"><code>'.$escape($token['c']).'</code></pre>' : '<code>'.$escape($token['c']).'</code>';
            } elseif (isset($token['img'])) {
                $html .= '[image : '.$escape($token['alt']).']';
            } else {
                $html .= '[annexe : '.$escape($token['ref']).']';
            }
        }

        return $html;
    }
}
