<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Feuille de style des e-mails sans commentaires ni espaces superflus : un e-mail plus léger
 * (Gmail coupe au-delà de 102 Ko) et pas de texte accentué dans <style>.
 */
final class EmailCssExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('email_css', self::compact(...), ['is_safe' => ['html']])];
    }

    public static function compact(string $css): string
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        $css = (string) preg_replace('~\s+~', ' ', $css);

        return trim((string) preg_replace('~\s*([{};:,>])\s*~', '$1', $css));
    }
}
