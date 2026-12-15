<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Appendix;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;

/**
 * Annexes du sujet : lettre de chaque annexe et renvois [annexe:clé] des questions.
 *
 * Les annexes sont lettrées A, B, C… dans l'ordre du sujet, comme dans l'éditeur
 * (assets/vue/lib/subject.js, appendixLetters).
 */
final class Appendices
{
    public const string KEY_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    /** @return array<string, string> clé => lettre */
    public static function letters(Exam $exam): array
    {
        $letters = [];
        foreach ($exam->getItems() as $item) {
            if ($item instanceof Appendix && !isset($letters[$item->getKey()])) {
                $letters[$item->getKey()] = self::letter(\count($letters));
            }
        }

        return $letters;
    }

    /** A … Z, puis AA, AB… */
    public static function letter(int $index): string
    {
        $letter = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = \chr(65 + ($n - 1) % 26).$letter;
        }

        return $letter;
    }

    /** Clé d'annexe : minuscules sans accents, chiffres et tirets (comme appendixKey côté éditeur). */
    public static function key(string $text): string
    {
        $ascii = (string) preg_replace('/\p{Mn}+/u', '', (string) \Normalizer::normalize($text, \Normalizer::FORM_D));
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');

        return rtrim(substr($key, 0, Appendix::MAX_KEY), '-');
    }

    /**
     * Une clé libre parmi les annexes du sujet (modèle JSON), tirée de $wanted.
     *
     * @param list<array<string, mixed>> $items
     */
    public static function freeKey(array $items, string $wanted): string
    {
        $used = [];
        foreach ($items as $item) {
            if ('ann' === ($item['k'] ?? null) && \is_string($item['id'] ?? null)) {
                $used[$item['id']] = true;
            }
        }
        $base = '' !== self::key($wanted) ? self::key($wanted) : 'annexe';
        $key = $base;
        for ($n = 2; isset($used[$key]); ++$n) {
            $key = substr($base, 0, 36).'-'.$n;
        }

        return $key;
    }

    /** @return list<Appendix> */
    public static function of(Exam $exam): array
    {
        return array_values(array_filter($exam->getItems()->toArray(), static fn ($item): bool => $item instanceof Appendix));
    }

    /**
     * Renvois vers une annexe qui n'existe pas : la copie imprimerait « annexe ? ».
     *
     * @return list<string>
     */
    public static function problems(Exam $exam): array
    {
        $letters = self::letters($exam);
        $problems = [];
        $number = 0;
        foreach ($exam->getItems() as $item) {
            $texts = match (true) {
                $item instanceof Question => [$item->getStatement(), ...array_map(static fn ($a): string => $a->getText(), $item->getAnswers()->getValues())],
                $item instanceof SharedText => [$item->getHeading(), $item->getBody()],
                $item instanceof Appendix => [$item->getTitle(), $item->getBody()],
                $item instanceof Section => [$item->getTitle(), $item->getIntro()],
                default => [],
            };
            $where = $item instanceof Question ? \sprintf('La question %d', ++$number) : 'Le sujet';
            foreach ($texts as $text) {
                foreach (RichText::tokens($text) as $token) {
                    if (isset($token['ref']) && !isset($letters[$token['ref']])) {
                        $problems[] = \sprintf('%s renvoie à l\'annexe « %s », qui n\'existe pas.', $where, $token['ref']);
                    }
                }
            }
        }

        return array_values(array_unique($problems));
    }
}
