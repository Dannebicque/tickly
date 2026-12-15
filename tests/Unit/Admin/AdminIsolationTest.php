<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;

/**
 * L'administration ne lit jamais le contenu des épreuves ni les données des élèves.
 *
 * Garde-fou par le code : ni le contrôleur, ni src/Admin, ni les gabarits admin/ ne citent
 * les entités ou dépôts qui portent ces contenus. Seul UserDirectory peut nommer Exam,
 * et seulement dans un COUNT. Les requêtes SQL brutes (tableau de bord, santé du service)
 * ne lisent que des tables permises, et celles des épreuves, scans et PDF seulement pour compter.
 */
final class AdminIsolationTest extends TestCase
{
    private const array FORBIDDEN = [
        'Student', 'StudentList', 'ScanPage', 'ScanFile', 'ScanDeposit', 'Question', 'Answer',
        'Appendix', 'SharedText', 'Section', 'SubjectItem', 'Scoring', 'ExamSettings', 'ExamRepository',
        'App\\Identification', 'App\\Grading', 'App\\Print', 'App\\Scan', 'App\\Deposit', 'App\\Roster',
    ];

    /** Tables que les requêtes SQL de l'administration peuvent lire. */
    private const array SQL_TABLES = ['app_user', 'access_grant', 'usage_event', 'admin_audit_entry', 'messenger_messages'];

    /** Tables lues seulement dans un COUNT (sur la même ligne). */
    private const array SQL_COUNTED = ['exam', 'scan_file', 'scan_deposit', 'print_job'];

    public function testAdminCodeDoesNotReachEvaluationsOrStudents(): void
    {
        $files = self::files();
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

    public function testRawSqlOnlyReadsAllowedTables(): void
    {
        $checked = 0;
        foreach (self::files() as $file) {
            if (!str_ends_with($file, '.php')) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
                if (!preg_match_all('/\b(?:FROM|JOIN)\s+([a-z_]+)\b/', $line, $matches)) {
                    continue;
                }
                foreach ($matches[1] as $table) {
                    ++$checked;
                    if (\in_array($table, self::SQL_COUNTED, true)) {
                        self::assertStringContainsString('COUNT(', $line, \sprintf('%s lit %s sans compter.', basename($file), $table));
                        continue;
                    }
                    self::assertContains($table, self::SQL_TABLES, \sprintf('%s lit la table %s.', basename($file), $table));
                }
            }
        }
        self::assertGreaterThan(5, $checked, 'Les requêtes du tableau de bord sont bien vérifiées.');
    }

    /** @return list<string> */
    private static function files(): array
    {
        $root = \dirname(__DIR__, 3);

        return [$root.'/src/Controller/AdminController.php', ...glob($root.'/src/Admin/*.php') ?: [], ...glob($root.'/templates/admin/*.twig') ?: []];
    }
}
