<?php

declare(strict_types=1);

namespace App\Format;

/**
 * Compte rendu d'un import refusé ou repris avec des remarques : chaque erreur est située par sa
 * ligne dans le fichier, et le fichier peut être rendu annoté (commentaires « # » d'AMC-TXT ou « % »
 * de LaTeX, ignorés à la relecture) pour être corrigé puis importé à nouveau.
 */
final readonly class ImportReport
{
    public const PREFIX = '# Tickly';

    /**
     * @param list<array{line: ?int, position: int, message: string}> $errors éléments refusés : rien n'est importé
     * @param list<array{line: int, message: string}>                 $notes  remarques qui n'empêchent pas l'import
     */
    public function __construct(
        public array $errors,
        public array $notes = [],
    ) {
    }

    /**
     * @param array<int, string> $problems message par position d'élément (SubjectMapper::problems)
     */
    public static function fromProblems(ImportResult $result, array $problems): self
    {
        $errors = [];
        foreach ($problems as $position => $message) {
            $errors[] = ['line' => $result->lineOf($position), 'position' => $position, 'message' => $message];
        }

        return new self($errors, $result->notes);
    }

    /** Message d'une erreur, situé par sa ligne quand elle est connue. */
    public static function describe(?int $line, string $message, int $position = 0): string
    {
        $message = mb_strtoupper(mb_substr($message, 0, 1)).mb_substr($message, 1);

        return null !== $line ? \sprintf('Ligne %d : %s', $line, $message) : ($position > 0 ? \sprintf('Élément %d : %s', $position, $message) : $message);
    }

    /**
     * Les erreurs sont-elles toutes situées dans le fichier ? Seuls les lecteurs AMC (AMC-TXT, LaTeX)
     * connaissent les lignes ; l'annotation y est écrite en commentaires (« # » ou « % »).
     */
    public function isLocated(): bool
    {
        return [] !== $this->errors && [] === array_filter($this->errors, static fn (array $e): bool => null === $e['line']);
    }

    /**
     * Le texte reçu, avec au-dessus de chaque ligne en cause un commentaire qui dit ce qui ne va pas.
     * Les commentaires d'une version précédemment annotée sont retirés : le fichier ne s'alourdit pas.
     */
    public function annotate(string $text, string $comment = '#'): string
    {
        $prefix = $comment.' Tickly';
        $comments = [];
        foreach ($this->errors as $error) {
            if (null !== $error['line']) {
                $comments[$error['line']][] = $prefix.', erreur : '.$error['message'];
            }
        }
        foreach ($this->notes as $note) {
            $comments[$note['line']][] = $prefix.', remarque : '.$note['message'];
        }

        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $i => $line) {
            foreach ($comments[$i + 1] ?? [] as $comment) {
                $out[] = $comment;
            }
            if (!str_starts_with($line, $prefix.', ')) {
                $out[] = $line;
            }
        }

        return implode("\n", $out);
    }
}
