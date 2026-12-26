<?php

declare(strict_types=1);

namespace App\Print;

use App\Entity\Exam;
use App\Exam\ExamImages;
use App\Storage\DiskUsage;
use App\Typst\TypstRenderer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessFailedException;

/**
 * Génère les copies d'une épreuve avec Typst et garde le PDF obtenu.
 *
 * La génération des copies et du corrigé se fait en tâche de fond (PrintJobs, GeneratePrintDocumentHandler) :
 * plusieurs centaines de copies dépassent le temps d'une requête. Seule la copie n° 1 d'exemple reste immédiate.
 */
final readonly class CopyGenerator
{
    public const string TEMPLATE = 'epreuve.typ';
    private const int MAX_PAGES = 512;

    public function __construct(
        private CopyBuilder $builder,
        private AnswerKeyBuilder $answerKeys,
        private TypstRenderer $renderer,
        private ExamImages $images,
        #[Autowire('%app.copies_dir%')]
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
        $result = $this->render($exam, null, ['<tk-box>', '<tk-copy>']);
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->path($exam), $result['pdf']);
        // Position des cases de chaque page, pour la lecture des scans (scanner/tickly_scanner/layout.py)
        $filesystem->dumpFile($this->layoutPath($exam), json_encode([
            'boxes' => $result['queries']['<tk-box>'],
            'copies' => $result['queries']['<tk-copy>'],
        ], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR));
        $exam->markCopiesGenerated();
    }

    /** La copie n° 1 telle qu'elle sera imprimée, sans rien figer. */
    public function sample(Exam $exam): string
    {
        return $this->render($exam, [1])['pdf'];
    }

    /** Le corrigé : bonnes réponses du sujet et lettres à cocher sur chaque copie. */
    public function answerKey(Exam $exam): string
    {
        return $this->renderer->renderWithData('corrige.typ', $this->answerKeys->build($exam), $this->images->typstFiles($exam));
    }

    /**
     * Prépare et garde le corrigé des copies générées. Il est refait quand une bonne réponse change
     * (permis après la génération) : son empreinte suit les données du corrigé.
     */
    public function storeAnswerKey(Exam $exam): void
    {
        $data = $this->answerKeys->build($exam);
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->answerKeyPath($exam), $this->renderer->renderWithData('corrige.typ', $data, $this->images->typstFiles($exam)));
        $filesystem->dumpFile($this->answerKeyPath($exam).'.sha1', $this->fingerprint($exam, $data));
    }

    /** Chemin du corrigé gardé, s'il correspond aux copies générées et au corrigé actuel. */
    public function storedAnswerKey(Exam $exam): ?string
    {
        $path = $this->answerKeyPath($exam);
        if (null === $this->storedPdf($exam) || !is_file($path) || !is_file($path.'.sha1')) {
            return null;
        }

        return file_get_contents($path.'.sha1') === $this->fingerprint($exam, $this->answerKeys->build($exam)) ? $path : null;
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(Exam $exam, array $data): string
    {
        return sha1(($exam->getCopiesGeneratedAt()?->format(\DATE_ATOM) ?? '').json_encode($data, \JSON_THROW_ON_ERROR));
    }

    /**
     * Les QR codes sont préparés pour un nombre de pages par copie : si une copie est plus
     * longue, Typst s'arrête sur « tickly:qr-pages » et on recommence avec davantage.
     *
     * @param list<int>|null $copies
     * @param list<string>   $selectors
     *
     * @return array{pdf: string, queries: array<string, list<mixed>>}
     */
    private function render(Exam $exam, ?array $copies = null, array $selectors = []): array
    {
        for ($pages = CopyBuilder::QR_PAGES;; $pages *= 8) {
            try {
                return $this->renderer->renderAndQuery(self::TEMPLATE, $this->builder->build($exam, $copies, $pages), $selectors, $this->images->typstFiles($exam));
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

    /** Position des cases des copies générées, s'il est à jour. */
    public function storedLayout(Exam $exam): ?string
    {
        $path = $this->layoutPath($exam);

        return null !== $exam->getCopiesGeneratedAt() && is_file($path) ? $path : null;
    }

    /** Le sujet a changé : le PDF ne correspond plus, on le retire. */
    public function discard(Exam $exam): void
    {
        if ($exam->markCopiesOutdated()) {
            $this->remove($exam);
        }
    }

    /** L'épreuve ou le compte est supprimé : les copies générées partent aussi. */
    public function remove(Exam $exam): void
    {
        (new Filesystem())->remove($this->files($exam));
    }

    /** Octets occupés par les copies générées et le corrigé. */
    public function bytes(Exam $exam): int
    {
        return DiskUsage::of(...$this->files($exam));
    }

    /** @return list<string> */
    private function files(Exam $exam): array
    {
        return [$this->path($exam), $this->layoutPath($exam), $this->answerKeyPath($exam), $this->answerKeyPath($exam).'.sha1'];
    }

    private function answerKeyPath(Exam $exam): string
    {
        return \sprintf('%s/%d.corrige.pdf', $this->storageDir, $exam->getId() ?? 0);
    }

    private function layoutPath(Exam $exam): string
    {
        return \sprintf('%s/%d.layout.json', $this->storageDir, $exam->getId() ?? 0);
    }

    private function path(Exam $exam): string
    {
        return \sprintf('%s/%d.pdf', $this->storageDir, $exam->getId() ?? 0);
    }
}
