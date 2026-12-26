<?php

declare(strict_types=1);

namespace App\Scan;

use App\Entity\Exam;
use App\Entity\ScanDeposit;
use App\Entity\ScanFile;
use App\Entity\ScanPage;
use App\Entity\User;
use App\Storage\DiskUsage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Range les fichiers de scans déposés : un dossier par épreuve, des noms aléatoires.
 * Les dépôts depuis l'accueil (toutes épreuves confondues) ont un dossier par enseignant.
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
        $storedName = self::randomName($upload);
        $upload->move($this->examDirectory($exam), $storedName);

        return new ScanFile($exam, $upload->getClientOriginalName(), $storedName);
    }

    /** Fiche d'un nouveau fichier PDF de l'épreuve, à écrire en path() (pages triées d'un dépôt). */
    public function newExamFile(Exam $exam, string $originalName): ScanFile
    {
        (new Filesystem())->mkdir($this->examDirectory($exam));

        return new ScanFile($exam, $originalName, bin2hex(random_bytes(16)).'.pdf');
    }

    /** Range un fichier déposé depuis l'accueil, avant son tri. */
    public function storeDeposit(User $owner, UploadedFile $upload): ScanDeposit
    {
        $storedName = self::randomName($upload);
        $upload->move($this->ownerDirectory($owner), $storedName);

        return new ScanDeposit($owner, $upload->getClientOriginalName(), $storedName);
    }

    public function depositPath(ScanDeposit $deposit): string
    {
        return $this->ownerDirectory($deposit->getOwner()).'/'.$deposit->getStoredName();
    }

    /** Vignettes des pages du dépôt, montrées dans la file « à rattacher à la main ». */
    public function thumbsDirectory(ScanDeposit $deposit): string
    {
        return \sprintf('%s/vignettes/%d', $this->ownerDirectory($deposit->getOwner()), $deposit->getId() ?? 0);
    }

    public function thumbPath(ScanDeposit $deposit, ?string $thumb): ?string
    {
        if (null === $thumb || 1 !== preg_match('/^\d+\.png$/', $thumb)) {
            return null;
        }
        $path = $this->thumbsDirectory($deposit).'/'.$thumb;

        return is_file($path) ? $path : null;
    }

    public function removeThumb(ScanDeposit $deposit, ?string $thumb): void
    {
        if (null !== $path = $this->thumbPath($deposit, $thumb)) {
            (new Filesystem())->remove($path);
        }
    }

    /** Fichier PDF temporaire dans le dossier de l'épreuve (copies annotées), à effacer après l'envoi. */
    public function temporaryPdf(Exam $exam): string
    {
        return \sprintf('%s/annotees/%s.pdf', $this->examDirectory($exam), bin2hex(random_bytes(12)));
    }

    /** Le fichier déposé et ses vignettes ; les pages déjà rattachées restent dans leur épreuve. */
    public function removeDeposit(ScanDeposit $deposit): void
    {
        (new Filesystem())->remove([$this->depositPath($deposit), $this->thumbsDirectory($deposit)]);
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

    /** Le compte est supprimé : ses dépôts depuis l'accueil partent avec lui. */
    public function removeOwnerDeposits(User $owner): void
    {
        (new Filesystem())->remove($this->ownerDirectory($owner));
    }

    /** Octets occupés par les scans de l'épreuve, pages à vérifier comprises. */
    public function examBytes(Exam $exam): int
    {
        return DiskUsage::of($this->examDirectory($exam));
    }

    /** Octets occupés par les dépôts depuis l'accueil, vignettes comprises. */
    public function ownerDepositBytes(User $owner): int
    {
        return DiskUsage::of($this->ownerDirectory($owner));
    }

    private static function randomName(UploadedFile $upload): string
    {
        $extension = match ($upload->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };

        return \sprintf('%s.%s', bin2hex(random_bytes(16)), $extension);
    }

    private function ownerDirectory(User $owner): string
    {
        return \sprintf('%s/depots/%d', $this->directory, $owner->getId() ?? 0);
    }

    private function examDirectory(Exam $exam): string
    {
        return \sprintf('%s/%d', $this->directory, $exam->getId() ?? 0);
    }
}
