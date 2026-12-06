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
        $source = $this->templateDir.'/'.$template;
        if (!is_file($source)) {
            throw new \InvalidArgumentException(\sprintf('Gabarit Typst introuvable : %s', $template));
        }

        $filesystem = new Filesystem();
        $output = $filesystem->tempnam(sys_get_temp_dir(), 'tickly-', '.pdf');

        $command = [$this->typstBin, 'compile', '--root', $this->templateDir];
        foreach ($inputs as $key => $value) {
            $command[] = '--input';
            $command[] = $key.'='.$value;
        }
        $command[] = $source;
        $command[] = $output;

        $process = new Process($command, $this->templateDir, timeout: 60);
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
