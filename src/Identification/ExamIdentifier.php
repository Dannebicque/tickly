<?php

declare(strict_types=1);

namespace App\Identification;

use App\Entity\Exam;
use App\Entity\ScanPage;
use App\Repository\ScanFileRepository;

/**
 * Identification des copies d'une épreuve : scans lus, liste d'élèves rattachée et choix de l'enseignant.
 */
final readonly class ExamIdentifier
{
    public function __construct(private ScanFileRepository $scanFiles)
    {
    }

    /**
     * @return array{identification: Identification, sheets: array<int, array{read: ?string, page: ?ScanPage, region: ?array{x: float, y: float, w: float, h: float}}>}|null
     *                                                                                                                                                                       null sans liste d'élèves
     */
    public function identify(Exam $exam): ?array
    {
        $list = $exam->getStudentList();
        if (null === $list) {
            return null;
        }
        $students = [];
        foreach ($list->getStudents() as $student) {
            $students[(int) $student->getId()] = $student;
        }
        $sheets = CopySheets::of($this->scanFiles->findByExam($exam));

        return [
            'identification' => Identification::of(array_map(static fn (array $s): ?string => $s['read'], $sheets), $students, $exam->getCopyAssignments()),
            'sheets' => $sheets,
        ];
    }
}
