<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Exam;
use App\Print\CopyBuilder;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * copy_preview(exam) : réglages de l'aperçu de la copie (îlot PaperPreview), repris de ceux de la copie imprimée.
 */
final class CopyPreviewExtension extends AbstractExtension
{
    public function __construct(private readonly CopyBuilder $builder)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('copy_preview', $this->builder->previewSettings(...)),
        ];
    }
}
