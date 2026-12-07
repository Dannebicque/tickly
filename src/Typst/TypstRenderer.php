<?php

declare(strict_types=1);

namespace App\Typst;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Compile un gabarit Typst de templates/typst/ en PDF.
 *
 * La version de Typst est figée dans le Dockerfile (TYPST_VERSION) : une même
 * épreuve doit donner exactement la même copie d'une génération à l'autre.
 */
final readonly class TypstRenderer
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/templates/typst')]
        private string $templateDir,
        #[Autowire('%env(TYPST_BIN)%')]
        private string $typstBin,
    ) {
    }

    public function isAvailable(): bool
    {
        $process = new Process([$this->typstBin, '--version']);
        try {
            $process->run();
        } catch (\Throwable) {
            return false;
        }

        return $process->isSuccessful();
    }

    public function version(): ?string
    {
        $process = new Process([$this->typstBin, '--version']);
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : null;
    }

    /**
     * @param array<string, string> $inputs valeurs lues dans le gabarit par sys.inputs
     *
     * @return string le contenu du PDF
     */
    public function render(string $template, array $inputs = []): string
    {
        return $this->compile($this->templateDir, $template, $inputs);
    }

    /**
     * Compile un gabarit avec des données JSON, lues par `json(sys.inputs.data)`.
     * Les données passent par un fichier : trop volumineuses pour la ligne de commande.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $files fichiers à placer à côté du gabarit : chemin relatif => chemin sur le disque
     *
     * @return string le contenu du PDF
     */
    public function renderWithData(string $template, array $data, array $files = []): string
    {
        return $this->renderAndQuery($template, $data, [], $files)['pdf'];
    }

    /**
     * Compile avec des données JSON, puis relève des éléments du document par `typst query`
     * (métadonnées étiquetées, par exemple la position des cases à lire sur les scans).
     *
     * @param array<string, mixed>  $data
     * @param list<string>          $selectors étiquettes Typst, par exemple « <tk-box> »
     * @param array<string, string> $files     fichiers à placer à côté du gabarit (images du sujet)
     *
     * @return array{pdf: string, queries: array<string, list<mixed>>} pour chaque sélecteur, la valeur de chaque élément trouvé
     */
    public function renderAndQuery(string $template, array $data, array $selectors = [], array $files = []): array
    {
        $filesystem = new Filesystem();
        $workDir = $filesystem->tempnam(sys_get_temp_dir(), 'tickly-typst-');
        $filesystem->remove($workDir);
        try {
            // Gabarits et images copiés à côté des données : Typst ne lit rien hors de sa racine
            $filesystem->mirror($this->templateDir, $workDir);
            foreach ($files as $relative => $source) {
                if (str_contains($relative, '..')) {
                    throw new \InvalidArgumentException(\sprintf('Chemin refusé : %s', $relative));
                }
                $filesystem->copy($source, $workDir.'/'.$relative);
            }
            $filesystem->dumpFile($workDir.'/data.json', json_encode($data, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
            $inputs = ['data' => 'data.json'];

            $queries = [];
            foreach ($selectors as $selector) {
                $queries[$selector] = $this->query($workDir, $template, $inputs, $selector);
            }

            return ['pdf' => $this->compile($workDir, $template, $inputs), 'queries' => $queries];
        } finally {
            $filesystem->remove($workDir);
        }
    }

    /**
     * @param array<string, string> $inputs
     *
     * @return list<mixed>
     */
    private function query(string $root, string $template, array $inputs, string $selector): array
    {
        $command = [$this->typstBin, 'query', '--root', $root, ...$this->inputArguments($inputs), '--field', 'value', $root.'/'.$template, $selector];
        $process = new Process($command, $root, timeout: 600);
        $process->mustRun();
        $values = json_decode($process->getOutput(), true, 512, \JSON_THROW_ON_ERROR);

        return \is_array($values) ? array_values($values) : [];
    }

    /**
     * @param array<string, string> $inputs
     *
     * @return list<string>
     */
    private function inputArguments(array $inputs): array
    {
        $arguments = [];
        foreach ($inputs as $key => $value) {
            $arguments[] = '--input';
            $arguments[] = $key.'='.$value;
        }

        return $arguments;
    }

    /**
     * @param array<string, string> $inputs
     */
    private function compile(string $root, string $template, array $inputs): string
    {
        $source = $root.'/'.$template;
        if (!is_file($source)) {
            throw new \InvalidArgumentException(\sprintf('Gabarit Typst introuvable : %s', $template));
        }

        $filesystem = new Filesystem();
        $output = $filesystem->tempnam(sys_get_temp_dir(), 'tickly-', '.pdf');

        $command = [$this->typstBin, 'compile', '--root', $root, ...$this->inputArguments($inputs), $source, $output];

        // Plusieurs centaines de copies : jusqu'à quelques minutes
        $process = new Process($command, $root, timeout: 600);
        $process->run();

        if (!$process->isSuccessful()) {
            $filesystem->remove($output);
            throw new ProcessFailedException($process);
        }

        try {
            return $filesystem->readFile($output);
        } finally {
            $filesystem->remove($output);
        }
    }
}
