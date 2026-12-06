<?php

declare(strict_types=1);

namespace App\Scan;

use App\Entity\Exam;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Range les fichiers de scans déposés : un dossier par épreuve, des noms aléatoires.
 *
 * Les scans contiennent l'écriture et le numéro des élèves : ils sont effacés avec leur
 * épreuve, et le dossier n'est jamais servi directement par le serveur web.
 */
final readonly class ScanStorage
{
    public function __construct(
        #[Autowire('%app.scans_dir%')]
        private string $directory,
    ) {
    }

    /** Range le fichier envoyé et renvoie sa fiche, à enregistrer puis à faire lire. */
    public function store(Exam $exam, UploadedFile $upload): ScanFile
    {
        $extension = match ($upload->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };
        $storedName = \sprintf('%s.%s', bin2hex(random_bytes(16)), $extension);
        $upload->move($this->examDirectory($exam), $storedName);

        return new ScanFile($exam, $upload->getClientOriginalName(), $storedName);
    }

    public function path(ScanFile $file): string
    {
        return $this->examDirectory($file->getExam()).'/'.$file->getStoredName();
    }

    /** Dossier des pages à vérifier, redressées par le lecteur (une image PNG par page). */
    public function imagesDirectory(ScanFile $file): string
    {
        return \sprintf('%s/pages/%d', $this->examDirectory($file->getExam()), $file->getId() ?? 0);
    }

    /** Image redressée de la page, si le lecteur l'a gardée. */
    public function imagePath(ScanPage $page): ?string
    {
        $image = $page->getImage();
        if (null === $image || 1 !== preg_match('/^[\w-]+\.png$/', $image)) {
            return null;
        }
        $path = $this->imagesDirectory($page->getFile()).'/'.$image;

        return is_file($path) ? $path : null;
    }

    /** Images de la lecture précédente, avant une nouvelle lecture. */
    public function removeImages(ScanFile $file): void
    {
        (new Filesystem())->remove($this->imagesDirectory($file));
    }

    public function remove(ScanFile $file): void
    {
        (new Filesystem())->remove([$this->path($file), $this->imagesDirectory($file)]);
    }

    /** L'épreuve est supprimée : tous ses scans partent avec elle. */
    public function removeExam(Exam $exam): void
    {
        (new Filesystem())->remove($this->examDirectory($exam));
    }

    private function examDirectory(Exam $exam): string
    {
        return \sprintf('%s/%d', $this->directory, $exam->getId() ?? 0);
    }
}
