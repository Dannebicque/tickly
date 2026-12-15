<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;

/**
 * L'administration ne lit jamais le contenu des épreuves ni les données des élèves.
 *
 * Garde-fou par le code : ni le contrôleur, ni src/Admin, ni les gabarits admin/ ne citent
 * les entités ou dépôts qui portent ces contenus. Seul UserDirectory peut nommer Exam,
 * et seulement dans un COUNT.
 */
final class AdminIsolationTest extends TestCase
{
    private const array FORBIDDEN = [
        'Student', 'StudentList', 'ScanPage', 'ScanFile', 'ScanDeposit', 'Question', 'Answer',
        'Appendix', 'SharedText', 'Section', 'SubjectItem', 'Scoring', 'ExamSettings', 'ExamRepository',
        'App\\Identification', 'App\\Grading', 'App\\Print', 'App\\Scan', 'App\\Deposit', 'App\\Roster',
    ];

    public function testAdminCodeDoesNotReachEvaluationsOrStudents(): void
    {
        $root = \dirname(__DIR__, 3);
        $files = [$root.'/src/Controller/AdminController.php', ...glob($root.'/src/Admin/*.php') ?: [], ...glob($root.'/templates/admin/*.twig') ?: []];
        self::assertGreaterThan(5, \count($files));

        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            foreach (self::FORBIDDEN as $name) {
                self::assertDoesNotMatchRegularExpression('/\b'.preg_quote($name, '/').'\b/', $code, \sprintf('%s cite %s.', basename($file), $name));
            }
            foreach (preg_split('/\R/', $code) ?: [] as $line) {
                if (preg_match('/App\\\\Entity\\\\Exam\b/', $line)) {
                    self::assertStringEndsWith('UserDirectory.php', $file, 'Seul UserDirectory nomme les épreuves.');
                    self::assertStringContainsString('COUNT(', $line, 'Les épreuves ne sont que comptées.');
                }
            }
        }
    }
}
