<?php

declare(strict_types=1);

namespace App\Demo;

use App\Entity\Exam;
use App\Entity\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Données factices des maquettes navigables.
 *
 * Tout est déterministe (même graine à chaque appel) pour que les écrans et
 * les tests restent stables. Aucune logique métier ici : les étapes encore
 * sans données réelles (scans, vérification, identification, notes) s'en servent,
 * et le compte de démonstration en est rempli.
 *
 * @phpstan-type Answer array{t: string, ok: bool}
 * @phpstan-type SubjectItem array{k: 'sec'|'grp'|'q', t?: string, x?: string, ty?: 'u'|'m'|'o', p?: float, l?: int, g?: bool, e?: string, a?: list<Answer>}
 * @phpstan-type Student array{num: string, firstName: string, lastName: string, points: list<float>, total: float, grade: float, absent: bool}
 * @phpstan-type Copy array{number: string, student: Student, mode: 'auto'|'manual'|'check'|'conflict', handwriting: string, read?: string}
 */
final class DemoData
{
    private const FIRST_NAMES = ['Inès', 'Lucas', 'Noah', 'Chloé', 'Adam', 'Jade', 'Malo', 'Léa', 'Hugo', 'Emma', 'Louis', 'Zoé', 'Gabriel', 'Lina', 'Arthur', 'Rose', 'Sacha', 'Nina', 'Yanis', 'Manon', 'Tom', 'Alice', 'Nolan', 'Lou', 'Ethan', 'Mila'];
    private const LAST_NAMES = ['Benali', 'Martin', 'Petit', 'Garnier', 'Moreau', 'Fontaine', 'Girard', 'Rousseau', 'Lambert', 'Durand', 'Lefèvre', 'Mercier', 'Bonnet', 'François', 'Faure', 'Roux', 'Blanc', 'Guérin', 'Muller', 'Henry', 'Perrin', 'Morel', 'Mathieu', 'Clément', 'Gauthier', 'Robin'];

    /** @var list<Student>|null */
    private ?array $students = null;

    /**
     * Les épreuves du compte de démonstration (chargées par `app:demo:charger`).
     *
     * @return list<array{slug: string, title: string, date: ?string, stepsDone: int, withSubject: bool}>
     */
    public function exams(): array
    {
        return [
            ['slug' => 'derivation', 'title' => 'Dérivation, contrôle 2', 'date' => '2026-12-12', 'stepsDone' => 4, 'withSubject' => true],
            ['slug' => 'r101', 'title' => 'Initiation au développement web, QCM final', 'date' => '2026-12-17', 'stepsDone' => 2, 'withSubject' => true],
            ['slug' => 'thermo', 'title' => 'Thermodynamique, évaluation diagnostique', 'date' => null, 'stepsDone' => 0, 'withSubject' => false],
            ['slug' => 'guerre-froide', 'title' => 'La guerre froide, QCM de révision', 'date' => '2026-11-28', 'stepsDone' => 7, 'withSubject' => true],
        ];
    }

    /** Une épreuve d'exemple, non enregistrée (design system). */
    public function exam(string $slug): Exam
    {
        foreach ($this->exams() as $data) {
            if ($data['slug'] === $slug) {
                return (new Exam(new User(), $data['title']))
                    ->setSlug($data['slug'])
                    ->setStepsDone($data['stepsDone'])
                    ->setExamDate(null === $data['date'] ? null : new \DateTimeImmutable($data['date']));
            }
        }

        throw new NotFoundHttpException(\sprintf('Épreuve « %s » introuvable.', $slug));
    }

    /** @return list<array{name: string, count: int, usedBy: string}> */
    public function studentLists(): array
    {
        return [
            ['name' => '1re spé maths, groupes A et B', 'count' => 52, 'usedBy' => 'Dérivation, contrôle 2'],
            ['name' => 'BUT MMI 1, promo entière', 'count' => 184, 'usedBy' => 'Initiation au développement web'],
            ['name' => 'L2 Physique, TD 3', 'count' => 31, 'usedBy' => 'Thermodynamique'],
            ['name' => 'Terminale, groupe 2', 'count' => 29, 'usedBy' => 'La guerre froide'],
        ];
    }

    /**
     * Le sujet : sections, textes communs et questions, dans l'ordre.
     * Même modèle JSON que l'îlot Vue de l'éditeur (assets/vue/lib/subject.js).
     *
     * @return list<SubjectItem>
     */
    public function subject(): array
    {
        return [
            ['k' => 'sec', 't' => 'Partie A : calcul de dérivées'],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'Quelle est la dérivée de $f(x)=x^2$ ?', 'a' => [['t' => '$2x$', 'ok' => true], ['t' => '$x$', 'ok' => false], ['t' => '$x^2/2$', 'ok' => false], ['t' => '$2$', 'ok' => false]]],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'La dérivée de $e^{3x}$ est :', 'a' => [['t' => '$3e^{3x}$', 'ok' => true], ['t' => '$e^{3x}$', 'ok' => false], ['t' => '$3xe^{3x-1}$', 'ok' => false]]],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => "Si \$f'(a)=0\$, la tangente à la courbe au point d'abscisse \$a\$ est :", 'a' => [['t' => 'horizontale', 'ok' => true], ['t' => 'verticale', 'ok' => false], ['t' => 'inexistante', 'ok' => false]]],
            ['k' => 'sec', 't' => "Partie B : étude d'une fonction"],
            ['k' => 'grp', 't' => 'Une fonction cubique', 'x' => 'On considère la fonction $f$ définie sur $\mathbb{R}$ par $f(x)=x^3-3x+1$.'],
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'g' => true, 'e' => "\$f'(x)\$ vaut :", 'a' => [['t' => '$3x^2-3$', 'ok' => true], ['t' => '$3x^2-3x$', 'ok' => false], ['t' => '$x^2-3$', 'ok' => false], ['t' => '$3x^2+1$', 'ok' => false]]],
            ['k' => 'q', 'ty' => 'm', 'p' => 2, 'g' => true, 'e' => 'Sur quels intervalles $f$ est-elle croissante ?', 'a' => [['t' => '$]-\infty\,;-1]$', 'ok' => true], ['t' => '$[-1\,;1]$', 'ok' => false], ['t' => '$[1\,;+\infty[$', 'ok' => true], ['t' => '$\mathbb{R}$', 'ok' => false]]],
            ['k' => 'q', 'ty' => 'o', 'p' => 3, 'l' => 6, 'g' => true, 'e' => 'Dressez le tableau de variations de $f$ en justifiant, puis donnez ses extremums locaux.', 'a' => []],
        ];
    }

    /** @return list<SubjectItem> */
    public function questions(): array
    {
        return array_values(array_filter($this->subject(), static fn (array $item): bool => 'q' === $item['k']));
    }

    public function totalPoints(): float
    {
        return array_sum(array_map(static fn (array $q): float => (float) ($q['p'] ?? 0), $this->questions()));
    }

    /**
     * Pages lues de l'épreuve « derivation », comme les renvoie le lecteur (scanner/tickly_scanner),
     * avec des points à vérifier : l'écran Vérification du compte de démonstration n'est pas vide.
     * Pas d'image de page : l'écran l'indique à la place de l'extrait.
     *
     * @return list<array<string, mixed>>
     */
    public function scanPages(): array
    {
        $answers = static fn (int $question, float $y, array $fills, string $type = 'u'): array => array_map(
            static fn (int $a, float $fill): array => [
                'kind' => 'answer', 'x' => 30.0 + $a * 14, 'y' => $y, 'size' => 4.6, 'question' => $question, 'answer' => $a, 'type' => $type,
                'fill' => $fill, 'state' => $fill >= 0.35 ? 'checked' : ($fill <= 0.12 ? 'empty' : 'doubtful'), 'confidence' => $fill > 0.12 && $fill < 0.35 ? 0.2 : 1.0,
            ],
            array_keys($fills),
            $fills,
        );
        $grid = static function (string $number): array {
            $boxes = [];
            foreach (str_split($number) as $digit => $value) {
                for ($v = 0; $v < 10; ++$v) {
                    $checked = (string) $v === $value;
                    $boxes[] = ['kind' => 'id', 'x' => 140.0 + $digit * 6, 'y' => 40.0 + $v * 6, 'size' => 4.6, 'digit' => $digit, 'value' => (string) $v,
                        'fill' => $checked ? 0.8 : 0.0, 'state' => $checked ? 'checked' : 'empty', 'confidence' => 1.0];
                }
            }

            return $boxes;
        };
        $page = static fn (int $filePage, int $copy, int $number, array $boxes, array $review): array => [
            'filePage' => $filePage, 'status' => 'ok', 'copy' => $copy, 'page' => $number, 'confidence' => [] === $review ? 1.0 : 0.2,
            'boxes' => $boxes, 'review' => $review, 'studentNumber' => null,
        ];

        return [
            $page(1, 17, 3, $answers(5, 120, [0.0, 0.24, 0.0, 0.0]), [['reason' => 'doubtful', 'kind' => 'answer', 'question' => 5, 'answer' => 1]]),
            $page(2, 23, 3, $answers(1, 60, [0.82, 0.0, 0.77, 0.0]), [['reason' => 'several-answers', 'kind' => 'answer', 'question' => 1]]),
            $page(3, 31, 1, $grid('2213?087'), [['reason' => 'id-missing', 'kind' => 'id', 'digit' => 4]]),
            $page(4, 34, 3, $answers(4, 90, [0.19, 0.0, 0.66], 'm'), [['reason' => 'doubtful', 'kind' => 'answer', 'question' => 4, 'answer' => 0]]),
            $page(5, 40, 3, $answers(2, 75, [0.0, 0.88, 0.0, 0.0]), []),
        ];
    }

    /**
     * Les 52 élèves de la liste, avec des résultats simulés et triés par nom.
     *
     * @return list<Student>
     */
    public function students(): array
    {
        if (null !== $this->students) {
            return $this->students;
        }

        $seed = 42;
        $random = static function () use (&$seed): float {
            $seed = $seed * 16807 % 2147483647;

            return $seed / 2147483647;
        };
        $difficulty = [0.86, 0.71, 0.79, 0.62, 0.48, 0.55];
        $questions = $this->questions();
        $total = $this->totalPoints();

        $students = [];
        for ($i = 0; $i < 52; ++$i) {
            $level = $random();
            $points = [];
            foreach ($questions as $j => $q) {
                $p = (float) ($q['p'] ?? 1);
                $chance = min(0.97, $difficulty[$j] + ($level - 0.5) * 0.6);
                $points[] = match ($q['ty'] ?? 'u') {
                    'u' => $random() < $chance ? $p : 0.0,
                    'o' => max(0.0, min($p, round(($chance * $p + ($random() - 0.5) * 1.2) * 2) / 2)),
                    default => $this->multipleScore($p, \count($q['a'] ?? []), $chance, $random),
                };
            }
            $sum = array_sum($points);
            $students[] = [
                'num' => '2213'.str_pad((string) (4000 + $i * 37), 4, '0', \STR_PAD_LEFT),
                'firstName' => self::FIRST_NAMES[($i * 7 + intdiv($i, 26) * 3) % 26],
                'lastName' => self::LAST_NAMES[$i % 26],
                'points' => $points,
                'total' => $sum,
                'grade' => round($sum / $total * 20 * 4) / 4,
                'absent' => 20 === $i,
            ];
        }

        // Élèves nommés dans les cas de vérification et le conflit d'identification
        $students[2] = ['num' => '22134087', 'firstName' => 'Noah', 'lastName' => 'Petit'] + $students[2];
        $students[15] = ['num' => '22134229', 'firstName' => 'Rose', 'lastName' => 'Roux'] + $students[15];
        $students[9] = ['num' => '22134223', 'firstName' => 'Gabriel', 'lastName' => 'Durand'] + $students[9];

        usort($students, static fn (array $a, array $b): int => [$a['lastName'], $a['firstName']] <=> [$b['lastName'], $b['firstName']]);

        return $this->students = $students;
    }

    /**
     * Copies scannées rapprochées des élèves (écran Identification).
     *
     * @return list<Copy>
     */
    public function copies(): array
    {
        $present = array_values(array_filter(
            $this->students(),
            static fn (array $s): bool => !$s['absent'] && !('Rose' === $s['firstName'] && 'Roux' === $s['lastName']),
        ));

        $copies = [];
        foreach ($present as $k => $student) {
            $copies[] = [
                'number' => str_pad((string) ($k + 1), 4, '0', \STR_PAD_LEFT),
                'student' => $student,
                'mode' => 'auto',
                'handwriting' => (0 === mb_strlen($student['firstName']) % 3 ? mb_substr($student['firstName'], 0, 1).'. ' : $student['firstName'].' ').$student['lastName'],
            ];
        }

        // Noah Petit (numéro ambigu) porte la copie 0031, Gabriel Durand la copie 0012
        $copies = $this->giveCopy($copies, '0031', '22134087');
        $copies = $this->giveCopy($copies, '0012', '22134223');
        foreach ($copies as $i => $copy) {
            if ('0031' === $copy['number']) {
                $copies[$i]['mode'] = 'check';
                $copies[$i]['handwriting'] = 'N. Petit';
            }
        }

        $gabriel = $this->student('Gabriel', 'Durand');
        $copies[] = ['number' => '0044', 'student' => $gabriel, 'mode' => 'conflict', 'handwriting' => 'Rose Roux', 'read' => '22134223'];
        usort($copies, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $copies;
    }

    /** @return list<Student> */
    public function absentStudents(): array
    {
        $withCopy = array_map(static fn (array $c): string => $c['student']['num'], $this->copies());

        return array_values(array_filter($this->students(), static fn (array $s): bool => !\in_array($s['num'], $withCopy, true)));
    }

    /**
     * Statistiques de l'écran Notes.
     *
     * @return array{mean: float, median: float, min: float, max: float, count: int, histogram: list<int>, success: list<float>}
     */
    public function gradeStats(): array
    {
        $present = array_values(array_filter($this->students(), static fn (array $s): bool => !$s['absent']));
        $grades = array_map(static fn (array $s): float => $s['grade'], $present);
        sort($grades);
        $n = \count($grades);

        $histogram = array_fill(0, 10, 0);
        foreach ($grades as $g) {
            ++$histogram[min(9, (int) floor($g / 2))];
        }

        $success = [];
        foreach ($this->questions() as $j => $q) {
            $sum = array_sum(array_map(static fn (array $s): float => $s['points'][$j], $present));
            $success[] = round($sum / ($n * (float) ($q['p'] ?? 1)) * 100);
        }

        return [
            'mean' => round(array_sum($grades) / $n, 2),
            'median' => 0 === $n % 2 ? ($grades[$n / 2 - 1] + $grades[$n / 2]) / 2 : $grades[intdiv($n, 2)],
            'min' => $grades[0],
            'max' => $grades[$n - 1],
            'count' => $n,
            'histogram' => $histogram,
            'success' => $success,
        ];
    }

    /**
     * Échange les numéros de copie pour que l'élève $studentNum porte la copie $number.
     *
     * @param list<Copy> $copies
     *
     * @return list<Copy>
     */
    private function giveCopy(array $copies, string $number, string $studentNum): array
    {
        $from = $to = null;
        foreach ($copies as $i => $copy) {
            if ($copy['student']['num'] === $studentNum) {
                $from = $i;
            }
            if ($copy['number'] === $number) {
                $to = $i;
            }
        }
        if (null !== $from && null !== $to) {
            [$copies[$from]['number'], $copies[$to]['number']] = [$copies[$to]['number'], $copies[$from]['number']];
        }

        return $copies;
    }

    /** @return Student */
    private function student(string $firstName, string $lastName): array
    {
        foreach ($this->students() as $s) {
            if ($s['firstName'] === $firstName && $s['lastName'] === $lastName) {
                return $s;
            }
        }

        throw new \LogicException(\sprintf('Élève factice %s %s absent.', $firstName, $lastName));
    }

    /** @param callable(): float $random */
    private function multipleScore(float $points, int $boxes, float $chance, callable $random): float
    {
        $right = 0;
        for ($b = 0; $b < $boxes; ++$b) {
            if ($random() < $chance + 0.1) {
                ++$right;
            }
        }

        return round($points * $right / max(1, $boxes) * 4) / 4;
    }
}
