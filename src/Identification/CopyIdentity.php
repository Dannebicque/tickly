<?php

declare(strict_types=1);

namespace App\Identification;

use App\Entity\Student;

/**
 * Une copie scannée et l'élève qui lui est rapproché.
 */
final readonly class CopyIdentity
{
    /**
     * @param ?string             $read        numéro lu sur la copie (ou saisi à la vérification)
     * @param ?Student            $student     élève associé ; pour un conflit, l'élève dont le numéro est lu
     * @param array<int, Student> $suggestions élèves sans copie au numéro proche, par identifiant, les plus proches d'abord
     */
    public function __construct(
        public int $copy,
        public ?string $read,
        public ?Student $student,
        public IdentityMode $mode,
        public array $suggestions = [],
    ) {
    }
}
