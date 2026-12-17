<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Question;

/**
 * Lignes de réponse d'une question rédigée : nombre de lignes, hauteur d'une ligne, pointillés ou cadre vide.
 * Mêmes notions que les options lines, lineheight et dots de \AMCOpen dans Auto Multiple Choice.
 *
 * Les valeurs par défaut sont aussi celles de templates/typst/rendu.json, lu par la copie (epreuve.typ)
 * et par l'aperçu (PaperPreview.vue) : un test vérifie qu'elles ne divergent pas.
 */
final readonly class AnswerLines
{
    public const int DEFAULT_COUNT = 5;
    /** Interligne d'un cahier (Seyès), en millimètres. */
    public const float DEFAULT_HEIGHT = 8.0;
    public const bool DEFAULT_DOTS = true;
    /** Hauteur de ligne d'AMC quand son sujet ne la précise pas (lineheight=1cm). */
    public const float AMC_HEIGHT = 10.0;

    public const int MAX_COUNT = 40;
    public const float MIN_HEIGHT = 4.0;
    public const float MAX_HEIGHT = 20.0;

    public function __construct(
        public int $count = self::DEFAULT_COUNT,
        public float $height = self::DEFAULT_HEIGHT,
        public bool $dots = self::DEFAULT_DOTS,
    ) {
    }

    public static function of(Question $question): self
    {
        return new self(
            $question->getLines() ?? self::DEFAULT_COUNT,
            $question->getLineHeight() ?? self::DEFAULT_HEIGHT,
            $question->getDottedLines() ?? self::DEFAULT_DOTS,
        );
    }

    /**
     * Une longueur écrite à la manière de LaTeX (« 0.5cm », « 7mm », « 12pt », « 1,2 cm »), en millimètres
     * arrondis au demi-millimètre ; null si l'unité est inconnue (em, ex, \baselineskip…).
     */
    public static function millimetres(string $length): ?float
    {
        if (!preg_match('/^\s*(\d+(?:[.,]\d+)?|[.,]\d+)\s*(mm|cm|in|pt|bp)\s*$/i', $length, $m)) {
            return null;
        }
        $value = (float) str_replace(',', '.', $m[1]);
        $mm = match (strtolower($m[2])) {
            'mm' => $value,
            'cm' => $value * 10,
            'in' => $value * 25.4,
            'pt' => $value * 25.4 / 72.27,
            default => $value * 25.4 / 72,
        };

        return round($mm * 2) / 2;
    }

    /** La hauteur ramenée dans les limites permises. */
    public static function clampHeight(float $height): float
    {
        return max(self::MIN_HEIGHT, min(self::MAX_HEIGHT, $height));
    }

    /** Hauteur en centimètres pour AMC (« 0.8cm »). */
    public static function amcLength(float $height): string
    {
        return rtrim(rtrim(number_format($height / 10, 2, '.', ''), '0'), '.').'cm';
    }
}
