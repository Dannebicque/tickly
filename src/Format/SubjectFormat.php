<?php

declare(strict_types=1);

namespace App\Format;

/** Formats de sujet que Tickly sait lire. */
enum SubjectFormat: string
{
    case Tickly = 'tickly';
    case AmcTxt = 'amc-txt';
    case Gift = 'gift';
    case AmcLatex = 'amc-latex';

    public function label(): string
    {
        return match ($this) {
            self::Tickly => 'Texte Tickly',
            self::AmcTxt => 'AMC-TXT (Auto Multiple Choice)',
            self::Gift => 'GIFT (Moodle)',
            self::AmcLatex => 'LaTeX (Auto Multiple Choice)',
        };
    }

    /** Commentaire d'une ligne dans ce format : sert à annoter le fichier refusé (ImportReport). */
    public function comment(): string
    {
        return self::AmcLatex === $this ? '%' : '#';
    }

    /** Extension du fichier annoté rendu à l'enseignant. */
    public function extension(): string
    {
        return self::AmcLatex === $this ? 'tex' : 'txt';
    }

    /**
     * Devine le format d'un texte. LaTeX d'AMC : environnements question, \\element ou \\documentclass ; GIFT : accolades de réponses ou ::titre:: ;
     * AMC-TXT : questions qui commencent par « * » ou en-têtes « Clé: valeur » ;
     * sinon le format Tickly (« # question »).
     */
    public static function detect(string $text): self
    {
        if (preg_match('/\\\\begin\{question(?:mult)?x?\}|^\s*\\\\(?:documentclass|element\s*\{)/m', $text)) {
            return self::AmcLatex;
        }
        if (preg_match('/^\s*::[^:]*::/m', $text) || preg_match('/\{\s*(?:[=~]|T(?:RUE)?\s*\}|F(?:ALSE)?\s*\}|#)/u', $text)) {
            return self::Gift;
        }
        if (preg_match('/^\*{1,2}(?:[\[{<(]|\s)/m', $text) || preg_match('/^(?:Title|Presentation|Lang|PaperSize|Code|ShuffleQuestions):/m', $text)) {
            return self::AmcTxt;
        }

        return self::Tickly;
    }
}
