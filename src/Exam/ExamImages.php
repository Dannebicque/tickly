<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Appendix;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Section;
use App\Entity\SharedText;
use App\Storage\DiskUsage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Images des sujets : un dossier par épreuve, hors de public/.
 *
 * Le nom d'une image est tiré de son contenu (empreinte) : une image envoyée ne peut pas être
 * remplacée par une autre sous le même nom. Le texte du sujet suffit donc à dire ce qui est
 * imprimé, et le verrou des épreuves générées (ExamLock) couvre aussi les images.
 */
final readonly class ExamImages
{
    public const int MAX_BYTES = 2 * 1024 * 1024;
    public const int MAX_PIXELS = 4000;
    public const int MAX_IMAGES = 50;
    private const array EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    public function __construct(
        #[Autowire('%app.images_dir%')]
        private string $storageDir,
    ) {
    }

    /**
     * Garde une image envoyée et renvoie son nom.
     *
     * @throws InvalidImageException
     */
    public function store(Exam $exam, File $file): string
    {
        $size = $file->getSize();
        if (false === $size || $size > self::MAX_BYTES) {
            throw new InvalidImageException('Image trop lourde : 2 Mo au plus. Réduisez-la ou enregistrez-la en JPEG.');
        }
        $extension = self::EXTENSIONS[(string) $file->getMimeType()] ?? null;
        $dimensions = null !== $extension ? @getimagesize($file->getPathname()) : false;
        if (null === $extension || false === $dimensions || !isset(self::EXTENSIONS[$dimensions['mime']])) {
            throw new InvalidImageException('Format non pris en charge : envoyez une image PNG ou JPEG.');
        }
        if ($dimensions[0] > self::MAX_PIXELS || $dimensions[1] > self::MAX_PIXELS) {
            throw new InvalidImageException(\sprintf('Image trop grande : %d pixels de côté au plus.', self::MAX_PIXELS));
        }

        $name = substr((string) hash_file('sha256', $file->getPathname()), 0, 16).'.'.self::EXTENSIONS[$dimensions['mime']];
        if (!\in_array($name, $this->names($exam), true) && \count($this->names($exam)) >= self::MAX_IMAGES) {
            throw new InvalidImageException(\sprintf('%d images au plus par épreuve.', self::MAX_IMAGES));
        }
        (new Filesystem())->copy($file->getPathname(), $this->dir($exam).'/'.$name);

        return $name;
    }

    /** Chemin d'une image de l'épreuve, ou null si le nom est invalide ou inconnu. */
    public function path(Exam $exam, string $name): ?string
    {
        if (!RichText::isImageName($name)) {
            return null;
        }
        $path = $this->dir($exam).'/'.$name;

        return is_file($path) ? $path : null;
    }

    /** @return list<string> */
    public function names(Exam $exam): array
    {
        $names = [];
        foreach (glob($this->dir($exam).'/*') ?: [] as $path) {
            if (RichText::isImageName(basename($path))) {
                $names[] = basename($path);
            }
        }
        sort($names);

        return $names;
    }

    /**
     * Fichiers à placer à côté du gabarit Typst : chemin relatif => chemin sur le disque.
     *
     * @return array<string, string>
     */
    public function typstFiles(Exam $exam): array
    {
        $files = [];
        foreach ($this->names($exam) as $name) {
            $files['images/'.$name] = $this->dir($exam).'/'.$name;
        }

        return $files;
    }

    /**
     * Ce qui empêche d'enregistrer le sujet : image sans texte alternatif ou introuvable.
     *
     * @return list<string>
     */
    public function problems(Exam $exam): array
    {
        $known = $this->names($exam);
        $problems = [];
        foreach (self::texts($exam) as $text) {
            foreach (RichText::tokens($text) as $token) {
                if (!isset($token['img'])) {
                    continue;
                }
                if ('' === trim($token['alt'])) {
                    $problems[] = \sprintf('L\'image %s n\'a pas de texte alternatif : décrivez-la entre les crochets, ![description](%1$s).', $token['img']);
                } elseif (!\in_array($token['img'], $known, true)) {
                    $problems[] = \sprintf('L\'image « %s » est introuvable : envoyez-la à nouveau.', $token['alt']);
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /** Duplication d'une épreuve : la copie reçoit les mêmes images. */
    public function copy(Exam $from, Exam $to): void
    {
        $filesystem = new Filesystem();
        foreach ($this->names($from) as $name) {
            $filesystem->copy($this->dir($from).'/'.$name, $this->dir($to).'/'.$name);
        }
    }

    /** L'épreuve ou le compte est supprimé : les images partent aussi. */
    public function remove(Exam $exam): void
    {
        (new Filesystem())->remove($this->dir($exam));
    }

    /** Octets occupés par les images de l'épreuve. */
    public function bytes(Exam $exam): int
    {
        return DiskUsage::of($this->dir($exam));
    }

    /** @return list<string> */
    private static function texts(Exam $exam): array
    {
        $texts = [];
        foreach ($exam->getItems() as $item) {
            if ($item instanceof Section) {
                array_push($texts, $item->getTitle(), $item->getIntro());
            } elseif ($item instanceof SharedText) {
                array_push($texts, $item->getHeading(), $item->getBody());
            } elseif ($item instanceof Appendix) {
                array_push($texts, $item->getTitle(), $item->getBody());
            } elseif ($item instanceof Question) {
                $texts[] = $item->getStatement();
                foreach ($item->getAnswers() as $answer) {
                    $texts[] = $answer->getText();
                }
            }
        }

        return $texts;
    }

    private function dir(Exam $exam): string
    {
        return \sprintf('%s/%d', $this->storageDir, $exam->getId() ?? 0);
    }
}
