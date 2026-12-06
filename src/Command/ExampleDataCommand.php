<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\DemoData;
use App\Exam\AnswerSheet;
use App\Exam\SubjectMapper;
use App\Print\CopyBuilder;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Données d'exemple de templates/typst/epreuve.typ : deux copies de l'épreuve « derivation »,
 * graine fixe. Elles servent à compiler le gabarit seul (CI, make copie) et aux tests de lecture
 * des scans (scanner/), qui connaissent la graine pour vérifier les QR codes.
 */
#[AsCommand(name: 'app:copie:exemple', description: 'Régénère templates/typst/exemple.json (données d\'exemple du gabarit des copies)')]
final readonly class ExampleDataCommand
{
    public const int SEED = 42;

    public function __construct(private DemoData $demo, private SubjectMapper $subjectMapper, private CopyBuilder $builder)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Fichier JSON à écrire')] string $output = 'templates/typst/exemple.json'): int
    {
        (new Filesystem())->dumpFile($output, $this->json());
        $io->success(\sprintf('Données d\'exemple écrites dans %s.', $output));

        return Command::SUCCESS;
    }

    public function json(): string
    {
        $exam = $this->demo->exam('derivation')->setShuffleSeed(self::SEED);
        $this->subjectMapper->replace($exam, $this->demo->subject());
        $exam->getSettings()->answerSheet = AnswerSheet::Inline;

        return json_encode($this->builder->build($exam, [1, 2]), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n";
    }
}
