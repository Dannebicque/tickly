<?php

declare(strict_types=1);

namespace App\Storage;

/**
 * Taille de fichiers et de dossiers. Un fichier effacé pendant la mesure (tâche de fond) est ignoré.
 */
final class DiskUsage
{
    /** Octets occupés par ces fichiers et dossiers ; ceux qui n'existent pas comptent pour 0. */
    public static function of(string ...$paths): int
    {
        $bytes = 0;
        foreach ($paths as $path) {
            if (is_file($path)) {
                $bytes += (int) @filesize($path);
            } elseif (is_dir($path)) {
                $bytes += self::directory($path);
            }
        }

        return $bytes;
    }

    private static function directory(string $directory): int
    {
        $bytes = 0;
        try {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                flags: \RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
            foreach ($files as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile()) {
                    $bytes += (int) @filesize($file->getPathname());
                }
            }
        } catch (\UnexpectedValueException) {
            // Dossier supprimé entre-temps
        }

        return $bytes;
    }
}
