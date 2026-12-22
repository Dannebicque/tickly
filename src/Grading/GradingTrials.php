<?php

declare(strict_types=1);

namespace App\Grading;

use App\Entity\Exam;
use App\Entity\GradingVersion;
use App\Exam\ExamLock;
use App\Exam\SubjectMapper;
use App\Repository\GradingVersionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Ajuster le barème après la correction : l'essai reste en session, les notes ne bougent pas ;
 * une fois enregistré, le barème remplacé est gardé pour pouvoir y revenir.
 */
final readonly class GradingTrials
{
    public function __construct(
        private ExamGrades $grades,
        private SubjectMapper $subjects,
        private GradingVersionRepository $versions,
        private EntityManagerInterface $entityManager,
        private RequestStack $requests,
    ) {
    }

    /** L'essai en cours ; null s'il n'y en a pas, ou si le sujet ou le barème a changé depuis. */
    public function current(Exam $exam): ?GradingSettings
    {
        $trial = $this->requests->getSession()->get(self::key($exam));
        if (!\is_array($trial)) {
            return null;
        }
        if ($trial['base'] !== $this->base($exam)) {
            $this->forget($exam);

            return null;
        }

        return GradingSettings::fromArray($trial['settings']);
    }

    /** Garde l'essai en session ; revenir au barème enregistré efface l'essai. */
    public function keep(Exam $exam, GradingSettings $settings): void
    {
        if ($settings->equals(GradingSettings::fromExam($exam))) {
            $this->forget($exam);

            return;
        }
        $this->requests->getSession()->set(self::key($exam), ['base' => $this->base($exam), 'settings' => $settings->toArray()]);
    }

    public function forget(Exam $exam): void
    {
        $this->requests->getSession()->remove(self::key($exam));
    }

    /** Notes avec le barème enregistré et avec l'essai ; l'épreuve est rendue telle quelle. */
    public function compare(Exam $exam, GradingSettings $settings): ?GradingComparison
    {
        $before = $this->grades->of($exam);
        if (null === $before) {
            return null;
        }
        $saved = GradingSettings::fromExam($exam);
        try {
            $settings->applyTo($exam);
            $after = $this->grades->of($exam);
        } finally {
            $saved->applyTo($exam);
        }

        return null === $after ? null : new GradingComparison($before, $after);
    }

    /**
     * Enregistre le barème et garde celui qu'il remplace.
     *
     * @return bool false si rien ne change
     */
    public function save(Exam $exam, GradingSettings $settings): bool
    {
        $saved = GradingSettings::fromExam($exam);
        $this->forget($exam);
        if ($settings->equals($saved)) {
            return false;
        }

        $sheet = $this->grades->of($exam);
        $stats = $sheet?->stats();
        $this->entityManager->persist(new GradingVersion($exam, $saved->toArray(), $this->subjectFingerprint($exam), $stats['mean'] ?? null, $sheet?->scale));
        $settings->applyTo($exam);
        $exam->touch();
        $this->entityManager->flush();
        $this->versions->prune($exam);

        return true;
    }

    /** @return list<GradingVersion> barèmes précédents qui correspondent encore au sujet, du plus récent au plus ancien */
    public function history(Exam $exam): array
    {
        return $this->versions->findBy(['exam' => $exam, 'subject' => $this->subjectFingerprint($exam)], ['id' => 'DESC']);
    }

    /** Ce qui est imprimé : les positions d'un barème gardé ne valent que pour ce sujet. */
    private function subjectFingerprint(Exam $exam): string
    {
        return sha1(ExamLock::printed($this->subjects->toArray($exam)));
    }

    /** Ce sur quoi porte un essai : le sujet et le barème enregistrés. */
    public function base(Exam $exam): string
    {
        return $this->subjectFingerprint($exam).GradingSettings::fromExam($exam)->signature();
    }

    private static function key(Exam $exam): string
    {
        return 'grading_trial_'.$exam->getId();
    }
}
