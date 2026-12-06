<?php

declare(strict_types=1);

namespace App\Print;

use App\Entity\Exam;
use App\Typst\TypstRenderer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessFailedException;

/**
 * Génère les copies d'une épreuve avec Typst et garde le PDF obtenu.
 *
 * La génération est synchrone pour l'instant : quelques secondes pour une classe.
 * Elle passera par Messenger quand les gros volumes (plusieurs centaines de copies) l'exigeront.
 */
final readonly class CopyGenerator
{
    public const string TEMPLATE = 'epreuve.typ';
    private const int MAX_PAGES = 512;

    public function __construct(
        private CopyBuilder $builder,
        private TypstRenderer $renderer,
        #[Autowire('%kernel.project_dir%/var/copies')]
        private string $storageDir,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->renderer->isAvailable();
    }

    /** Génère toutes les copies, fige le sujet et garde le PDF. */
    public function generate(Exam $exam): void
    {
        $pdf = $this->render($exam);
        (new Filesystem())->dumpFile($this->path($exam), $pdf);
        $exam->markCopiesGenerated();
    }

    /** La copie n° 1 telle qu'elle sera imprimée, sans rien figer. */
    public function sample(Exam $exam): string
    {
        return $this->render($exam, [1]);
    }

    /**
     * Les QR codes sont préparés pour un nombre de pages par copie : si une copie est plus
     * longue, Typst s'arrête sur « tickly:qr-pages » et on recommence avec davantage.
     *
     * @param list<int>|null $copies
     */
    private function render(Exam $exam, ?array $copies = null): string
    {
        for ($pages = CopyBuilder::QR_PAGES;; $pages *= 8) {
            try {
                return $this->renderer->renderWithData(self::TEMPLATE, $this->builder->build($exam, $copies, $pages));
            } catch (ProcessFailedException $e) {
                if ($pages >= self::MAX_PAGES || !str_contains($e->getProcess()->getErrorOutput(), 'tickly:qr-pages')) {
                    throw $e;
                }
            }
        }
    }

    /** Chemin du PDF des copies, s'il est à jour. */
    public function storedPdf(Exam $exam): ?string
    {
        $path = $this->path($exam);

        return null !== $exam->getCopiesGeneratedAt() && is_file($path) ? $path : null;
    }

    /** Le sujet a changé : le PDF ne correspond plus, on le retire. */
    public function discard(Exam $exam): void
    {
        if ($exam->markCopiesOutdated()) {
            (new Filesystem())->remove($this->path($exam));
        }
    }

    private function path(Exam $exam): string
    {
        return \sprintf('%s/%d.pdf', $this->storageDir, $exam->getId() ?? 0);
    }
}
