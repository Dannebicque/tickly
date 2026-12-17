<?php

declare(strict_types=1);

namespace App\Format;

/** Point d'entrée de l'import : choisit le lecteur selon le format (ou le devine). */
final readonly class SubjectImporter
{
    public function __construct(
        private TicklyText $tickly = new TicklyText(),
        private AmcTxtImporter $amcTxt = new AmcTxtImporter(),
        private GiftImporter $gift = new GiftImporter(),
        private AmcLatexImporter $amcLatex = new AmcLatexImporter(),
    ) {
    }

    public function import(string $text, ?SubjectFormat $format = null): ImportResult
    {
        $text = self::normalize($text);

        return match ($format ?? SubjectFormat::detect($text)) {
            SubjectFormat::Tickly => $this->tickly->parse($text),
            SubjectFormat::AmcTxt => $this->amcTxt->parse($text),
            SubjectFormat::Gift => $this->gift->parse($text),
            SubjectFormat::AmcLatex => $this->amcLatex->parse($text),
        };
    }

    /** Format choisi, ou deviné d'après le texte. */
    public function format(string $text, ?SubjectFormat $format = null): SubjectFormat
    {
        return $format ?? SubjectFormat::detect(self::normalize($text));
    }

    /** Fichiers enregistrés par Windows : marque d'ordre des octets et fins de ligne. */
    public static function normalize(string $text): string
    {
        return (string) preg_replace('/^\xEF\xBB\xBF/', '', str_replace("\r\n", "\n", $text));
    }
}
