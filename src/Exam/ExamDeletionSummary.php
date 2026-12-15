<?php

declare(strict_types=1);

namespace App\Exam;

/** Ce que la suppression d'une épreuve emporte : montré avant la confirmation. */
final readonly class ExamDeletionSummary
{
    public function __construct(
        public int $questions,
        public int $images,
        /** Copies du dernier PDF généré ; 0 si aucun PDF à jour. */
        public int $generatedCopies,
        public int $scanFiles,
        public int $scanPages,
        /** Fichiers de scans en attente de lecture ou en cours de lecture. */
        public int $pendingReadings,
        /** Choix faits à l'identification : copies attribuées ou écartées, absences. */
        public int $identifications,
    ) {
    }

    /** Des scans ont été lus : les notes calculées disparaissent avec eux. */
    public function hasGrades(): bool
    {
        return $this->scanPages > 0;
    }
}
