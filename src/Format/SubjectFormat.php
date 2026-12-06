<?php

declare(strict_types=1);

namespace App\Format;

/** Formats de sujet que Tickly sait lire. */
enum SubjectFormat: string
{
    case Tickly = 'tickly';
    case AmcTxt = 'amc-txt';
    case Gift = 'gift';

    public function label(): string
    {
        return match ($this) {
            self::Tickly => 'Texte Tickly',
            self::AmcTxt => 'AMC-TXT (Auto Multiple Choice)',
            self::Gift => 'GIFT (Moodle)',
        };
    }

    /**
     * Devine le format d'un texte. GIFT : accolades de réponses ou ::titre:: ;
     * AMC-TXT : questions qui commencent par « * » ou en-têtes « Clé: valeur » ;
     * sinon le format Tickly (« # question »).
     */
    public static function detect(string $text): self
    {
        if (preg_match('/^\s*::[^:]*::/m', $text) || preg_match('/\{\s*(?:[=~]|T(?:RUE)?\s*\}|F(?:ALSE)?\s*\}|#)/u', $text)) {
            return self::Gift;
        }
        if (preg_match('/^\*{1,2}(?:[\[{<(]|\s)/m', $text) || preg_match('/^(?:Title|Presentation|Lang|PaperSize|Code|ShuffleQuestions):/m', $text)) {
            return self::AmcTxt;
        }

        return self::Tickly;
    }
}
