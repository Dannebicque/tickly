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
 *
 * Le reste est du texte, avec ses formules $…$. Le code n'est jamais lu comme une formule.
 */
final class RichText
{
    private const string PATTERN = '/```([A-Za-z0-9+#._-]*)[ \t]*\R(.*?)\R?[ \t]*```|`([^`\n]+)`/su';

    /**
     * @return list<array{t: string}|array{c: string, lang: string, b: bool}>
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
            $tokens[] = $block
                ? ['c' => (string) $m[2][0], 'lang' => strtolower((string) $m[1][0]), 'b' => true]
                : ['c' => (string) $m[3][0], 'lang' => '', 'b' => false];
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

    /** Le texte contient-il du code ? */
    public static function hasCode(string $text): bool
    {
        return 1 === preg_match(self::PATTERN, $text);
    }
}
