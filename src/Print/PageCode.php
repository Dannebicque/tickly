<?php

declare(strict_types=1);

namespace App\Print;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Common\Version;
use BaconQrCode\Encoder\Encoder;

/**
 * Le QR code d'une page de copie : il dit à la lecture des scans de quelle épreuve,
 * de quelle copie et de quelle page il s'agit, quel que soit l'ordre des feuilles.
 *
 * Contenu (mode alphanumérique, lisible par n'importe quel lecteur) :
 *
 *     TK1:E42:C12:P3:7F2A9C
 *
 * - TK1 : format, version 1 ;
 * - E42 : identifiant de l'épreuve ; C12 : numéro de copie ; P3 : page dans la copie ;
 * - 7F2A9C : clé d'intégrité, HMAC-SHA256 tronqué, calculé avec la graine de l'épreuve.
 *   Une page d'une autre épreuve, d'une autre instance ou un code mal lu est refusé.
 *
 * Le symbole est toujours une version 3 (29 × 29 modules), correction Q (25 % du code
 * peut manquer) : même taille sur toutes les pages, marge de 2 modules autour.
 * Toute évolution du format change la version (TK2) : la lecture doit savoir relire les anciennes copies.
 */
final class PageCode
{
    public const string PREFIX = 'TK1';
    public const int QUIET_ZONE = 2;
    private const string PATTERN = '/^TK1:E(\d{1,10}):C(\d{1,5}):P(\d{1,3}):([0-9A-F]{6})$/';

    public static function content(int $examId, int $seed, int $copy, int $page): string
    {
        $payload = \sprintf('E%d:C%d:P%d', $examId, $copy, $page);

        return \sprintf('%s:%s:%s', self::PREFIX, $payload, self::check($payload, $seed));
    }

    /**
     * Relit un contenu ; null s'il n'est pas au format ou si la clé ne correspond pas.
     *
     * @return array{exam: int, copy: int, page: int}|null
     */
    public static function parse(string $content, int $seed): ?array
    {
        if (!preg_match(self::PATTERN, $content, $m)) {
            return null;
        }
        $payload = \sprintf('E%s:C%s:P%s', $m[1], $m[2], $m[3]);
        if (!hash_equals(self::check($payload, $seed), $m[4])) {
            return null;
        }

        return ['exam' => (int) $m[1], 'copy' => (int) $m[2], 'page' => (int) $m[3]];
    }

    /**
     * Les modules du symbole, marge comprise : une chaîne de 0 et de 1 par ligne.
     *
     * @return list<string>
     */
    public static function matrix(string $content): array
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::Q(), forcedVersion: Version::getVersionForNumber(3))->getMatrix();
        $size = $matrix->getWidth() + 2 * self::QUIET_ZONE;
        $blank = str_repeat('0', self::QUIET_ZONE);
        $rows = array_fill(0, self::QUIET_ZONE, str_repeat('0', $size));
        for ($y = 0; $y < $matrix->getHeight(); ++$y) {
            $row = '';
            for ($x = 0; $x < $matrix->getWidth(); ++$x) {
                $row .= 1 === $matrix->get($x, $y) ? '1' : '0';
            }
            $rows[] = $blank.$row.$blank;
        }

        return [...$rows, ...array_fill(0, self::QUIET_ZONE, str_repeat('0', $size))];
    }

    private static function check(string $payload, int $seed): string
    {
        return strtoupper(substr(hash_hmac('sha256', $payload, 'tickly-qr:'.$seed), 0, 6));
    }
}
