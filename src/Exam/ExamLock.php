<?php

declare(strict_types=1);

namespace App\Exam;

use App\Entity\Exam;
use App\Print\PrintJobs;
use App\Repository\ScanFileRepository;

/**
 * Verrou d'une épreuve dont les copies sont générées : le questionnaire et la mise en page doivent rester ceux
 * des copies distribuées, sinon la lecture des scans et les notes ne correspondent plus.
 *
 * - Verrouillé (copies générées) : tout ce qui change la copie imprimée ou sa lecture est refusé côté serveur
 *   (énoncés, réponses, ordre, sections, textes communs, mise en page, points d'une question rédigée).
 * - Reste permis : le corrigé (quelle réponse est juste) et le barème, qui ne changent ni la copie ni la lecture ;
 *   une fois des scans déposés, il faut confirmer, car les notes déjà calculées changent.
 * - Déverrouiller retire les copies générées, et n'est possible que sans scan : sinon, dupliquer l'épreuve.
 * - Pendant la génération (tâche de fond), le sujet est déjà verrouillé : les copies doivent sortir
 *   du sujet tel qu'il était à la demande.
 */
final readonly class ExamLock
{
    public const string LOCKED_MESSAGE = 'Les copies de cette épreuve sont générées : le sujet et la mise en page sont verrouillés pour rester identiques aux copies distribuées. Pour le modifier, déverrouillez l\'épreuve ou dupliquez-la depuis l\'encart « Sujet verrouillé » de l\'étape Questions.';
    public const string REGRADE_MESSAGE = 'Des scans sont déjà déposés : changer le corrigé ou le barème modifie les notes calculées. Confirmez pour enregistrer.';

    public function __construct(
        private ScanFileRepository $scanFiles,
        private PrintJobs $printJobs,
    ) {
    }

    public function isLocked(Exam $exam): bool
    {
        return null !== $exam->getCopiesGeneratedAt() || $this->isGenerating($exam);
    }

    /** Copies en attente ou en cours de génération. */
    public function isGenerating(Exam $exam): bool
    {
        return $this->printJobs->isGeneratingCopies($exam);
    }

    public function hasScans(Exam $exam): bool
    {
        return $this->scanFiles->count(['exam' => $exam]) > 0;
    }

    /** Les copies peuvent être retirées pour modifier à nouveau le sujet : pas tant que des scans en dépendent. */
    public function canUnlock(Exam $exam): bool
    {
        return null !== $exam->getCopiesGeneratedAt() && !$this->isGenerating($exam) && !$this->hasScans($exam);
    }

    /**
     * Ce qui empêche d'enregistrer ce nouveau sujet, ou null.
     *
     * @param list<array<string, mixed>> $before sujet enregistré (SubjectMapper::toArray)
     * @param list<array<string, mixed>> $after  sujet proposé, au même format
     *
     * @return array{code: 'locked'|'regrade', message: string}|null
     */
    public function subjectViolation(Exam $exam, array $before, array $after, bool $regradeConfirmed): ?array
    {
        if (!$this->isLocked($exam)) {
            return null;
        }
        if (self::printed($before) !== self::printed($after)) {
            return ['code' => 'locked', 'message' => self::LOCKED_MESSAGE];
        }
        if (!$regradeConfirmed && self::graded($before) !== self::graded($after) && $this->hasScans($exam)) {
            return ['code' => 'regrade', 'message' => self::REGRADE_MESSAGE];
        }

        return null;
    }

    /**
     * Ce qui est imprimé ou lu sur la copie : le sujet sans le corrigé, sans les barèmes,
     * sans les points des questions à cocher (les cases d'une question rédigée en dépendent).
     *
     * @param list<array<string, mixed>> $items
     */
    public static function printed(array $items): string
    {
        $printed = [];
        foreach ($items as $item) {
            unset($item['ss'], $item['sm'], $item['s']);
            if ('q' === ($item['k'] ?? null) && 'o' !== ($item['ty'] ?? null)) {
                unset($item['p']);
            }
            if (\is_array($item['a'] ?? null)) {
                $item['a'] = array_map(static fn (mixed $a): mixed => \is_array($a) ? array_diff_key($a, ['ok' => true, 's' => true]) : $a, $item['a']);
            }
            $printed[] = $item;
        }

        return (string) json_encode($printed);
    }

    /**
     * Ce qui fait les notes sans changer la copie : corrigé, barèmes, points des questions à cocher.
     *
     * @param list<array<string, mixed>> $items
     */
    public static function graded(array $items): string
    {
        $graded = [];
        foreach ($items as $item) {
            $graded[] = [
                $item['ss'] ?? null, $item['sm'] ?? null, $item['s'] ?? null, $item['p'] ?? null,
                array_map(static fn (mixed $a): array => \is_array($a) ? [$a['ok'] ?? null, $a['s'] ?? null] : [], \is_array($item['a'] ?? null) ? $item['a'] : []),
            ];
        }

        return (string) json_encode($graded);
    }

    /**
     * Réglages de l'écran « Mise en page et barème » qui changent la copie.
     */
    public static function printedSettings(Exam $exam): string
    {
        return serialize(get_object_vars($exam->getSettings()));
    }

    /** Réglages du barème et de la note finale, sans effet sur la copie. */
    public static function gradingSettings(Exam $exam): string
    {
        return serialize(get_object_vars($exam->getScoring()));
    }
}
