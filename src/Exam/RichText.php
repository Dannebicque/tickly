<?php

declare(strict_types=1);

namespace App\Exam;

/**
 * Mise en forme des textes du sujet (énoncés, réponses, textes communs), comme dans l'éditeur
 * (assets/vue/lib/richText.js) :
 *
 *   ```python        bloc de code, sur ses propres lignes, langage facultatif
 *   print("x")
 *   ```
 *   `x = 1`          code dans la phrase
 *   ![description](0123456789abcdef.png)   image envoyée avec l'épreuve (ExamImages), texte alternatif obligatoire
 *   [annexe:programme]                     renvoi à une annexe du sujet, imprimé « annexe A » (Appendices)
 *   **gras**, *italique*                   dans le texte (emphasis()), hors formules ; \* pour un astérisque
 *
 * Le reste est du texte, avec ses formules $…$. Le code n'est jamais lu comme une formule.
 */
final class RichText
{
    private const string IMAGE_NAME = '[a-f0-9]{16}\.(?:png|jpg)';
    private const string PATTERN = '/```([A-Za-z0-9+#._-]*)[ \t]*\R(.*?)\R?[ \t]*```|`([^`\n]+)`|!\[([^\]\n]*)\]\(('.self::IMAGE_NAME.')\)|\[annexe:([a-z0-9][a-z0-9-]{0,39})\]/su';

    /**
     * @return list<array{t: string}|array{c: string, lang: string, b: bool}|array{img: string, alt: string}|array{ref: string}>
     */
    public static function tokens(string $text): array
    {
        $tokens = [];
        $offset = 0;
        $afterBlock = false;
        preg_match_all(self::PATTERN, $text, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $m) {
            $start = (int) $m[0][1];
            $block = null !== $m[2][0];
            $before = substr($text, $offset, $start - $offset);
            // Le saut de ligne qui entoure un bloc appartient au bloc
            if ($afterBlock) {
                $before = (string) preg_replace('/^\r?\n/', '', $before);
            }
            if ($block) {
                $before = (string) preg_replace('/\r?\n$/', '', $before);
            }
            if ('' !== $before) {
                $tokens[] = ['t' => $before];
            }
            $tokens[] = match (true) {
                $block => ['c' => (string) $m[2][0], 'lang' => strtolower((string) $m[1][0]), 'b' => true],
                null !== $m[3][0] => ['c' => $m[3][0], 'lang' => '', 'b' => false],
                null !== $m[5][0] => ['img' => $m[5][0], 'alt' => (string) $m[4][0]],
                default => ['ref' => (string) $m[6][0]],
            };
            $offset = $start + \strlen((string) $m[0][0]);
            $afterBlock = $block;
        }
        $rest = substr($text, $offset);
        if ($afterBlock) {
            $rest = (string) preg_replace('/^\r?\n/', '', $rest);
        }
        if ('' !== $rest) {
            $tokens[] = ['t' => $rest];
        }

        return $tokens;
    }

    /**
     * Découpe un texte (hors code) en morceaux simples, en gras (**…**) ou en italique (*…*).
     * Les formules $…$ ne sont jamais coupées : un astérisque y reste un astérisque.
     * Un astérisque collé à une lettre ou un chiffre (2*3*4) n'ouvre ni ne ferme rien ; \* en écrit un.
     * Même règle que emphasisSpans() de assets/vue/lib/richText.js.
     *
     * @return list<array{string, ''|'b'|'i'}> texte et style de chaque morceau
     */
    public static function emphasis(string $text): array
    {
        if (!str_contains($text, '*')) {
            return [[$text, '']];
        }
        // Formules et astérisques échappés masqués (même longueur) : ils ne servent jamais de délimiteurs
        $masked = (string) preg_replace_callback('/(?<!\\\\)\$[^$]*(?<!\\\\)\$|\\\\\*/u', static fn (array $m): string => str_repeat("\x01", \strlen($m[0])), $text);
        $pattern = '/\*\*(?=\S)([^\n]+?)(?<=\S)\*\*|(?<![\p{L}\p{N}*\x01])\*(?=[^\s*])([^\n*]+?)(?<=\S)\*(?![\p{L}\p{N}*])/u';
        preg_match_all($pattern, $masked, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);

        $spans = [];
        $offset = 0;
        $plain = static fn (string $part): string => str_replace('\\*', '*', $part);
        foreach ($matches as $m) {
            $start = (int) $m[0][1];
            if ($start > $offset) {
                $spans[] = [$plain(substr($text, $offset, $start - $offset)), ''];
            }
            $bold = null !== $m[1][0];
            $inner = $bold ? $m[1] : $m[2];
            $spans[] = [$plain(substr($text, (int) $inner[1], \strlen((string) $inner[0]))), $bold ? 'b' : 'i'];
            $offset = $start + \strlen((string) $m[0][0]);
        }
        if ($offset < \strlen($text)) {
            $spans[] = [$plain(substr($text, $offset)), ''];
        }

        return $spans;
    }

    /** La ligne ouvre ou ferme-t-elle un bloc de code ? */
    public static function isFence(string $line): bool
    {
        return str_starts_with(trim($line), '```');
    }

    /** Nom d'image tel que l'attribue ExamImages (empreinte du contenu). */
    public static function isImageName(string $name): bool
    {
        return 1 === preg_match('/^'.self::IMAGE_NAME.'$/', $name);
    }

    /** Le texte contient-il du code ? */
    public static function hasCode(string $text): bool
    {
        return 1 === preg_match(self::PATTERN, $text);
    }
}
