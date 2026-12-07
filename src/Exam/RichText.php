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
