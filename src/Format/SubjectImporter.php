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
    ) {
    }

    public function import(string $text, ?SubjectFormat $format = null): ImportResult
    {
        // Fichiers enregistrés par Windows : marque d'ordre des octets et fins de ligne
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', str_replace("\r\n", "\n", $text));

        return match ($format ?? SubjectFormat::detect($text)) {
            SubjectFormat::Tickly => $this->tickly->parse($text),
            SubjectFormat::AmcTxt => $this->amcTxt->parse($text),
            SubjectFormat::Gift => $this->gift->parse($text),
        };
    }
}
