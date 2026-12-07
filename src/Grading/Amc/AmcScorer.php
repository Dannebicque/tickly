<?php

declare(strict_types=1);

namespace App\Grading\Amc;

/**
 * Calcul du barème d'une question, transposé d'AMC::Scoring (Auto Multiple Choice, GPL) :
 * mêmes réglages, mêmes variables, même ordre d'application.
 *
 * - aucune case cochée : v ; réponses incohérentes : e (plusieurs cases à une question à réponse unique,
 *   variable INVALID non nulle, requires.X manquant) ;
 * - réponse unique : valeur propre à la réponse cochée (« -2 »), sinon auto, sinon b si elle est juste et m sinon ;
 * - plusieurs réponses : somme, case par case, de b (case juste : cochée à raison ou laissée vide à raison)
 *   et de m (case fausse), puis décalage d, plancher p et plafond P ; haut=n revient à d=n-N,p=0 ;
 *   mz=n donne n si tout est juste, 0 sinon ;
 * - formula remplace b et m ; force, bforce et mforce imposent la note.
 *
 * Une instance suit une copie : setglobal passe d'une question aux suivantes.
 *
 * Logique reprise d'AMC::Scoring et AMC::ScoringEnv, © 2012-2026 Alexis Bienvenüe, sous GPL version 2
 * ou ultérieure (https://gitlab.com/jojo_boulix/auto-multiple-choice) : utilisée ici sous GPL 3,
 * compatible avec l'AGPL 3 de Tickly (article 13).
 */
final class AmcScorer
{
    /** Valeurs d'AMC quand rien n'est précisé. */
    public const string BASE = 'e=0,b=1,m=0,v=0,d=0,auto=-1';

    /** @var array<string, float> */
    private array $globals = [];

    /**
     * @param list<bool> $ticked case cochée ou non, par réponse dans l'ordre du sujet
     *
     * @throws ScoringException
     */
    public function score(AmcQuestion $question, array $ticked): AmcScore
    {
        return $this->compute($question, $ticked, false, $this->globals);
    }

    /**
     * Points d'une copie parfaite, ou MAX s'il est donné.
     *
     * @throws ScoringException
     */
    public function max(AmcQuestion $question): float
    {
        $globals = $this->globals;
        $env = $this->env($question, $globals);
        if ($env->has('MAX')) {
            return (float) $env->get('MAX');
        }

        return $this->compute($question, $question->correct, true, $globals)->points;
    }

    /**
     * Barème de la question en une seule chaîne AMC, niveaux empilés selon les règles de Tickly
     * (pour l'export AMC-TXT) ; les valeurs par défaut d'AMC sont omises.
     *
     * @throws ScoringException
     */
    public function flatten(AmcQuestion $question): string
    {
        $globals = [];
        $base = [];
        foreach (Directives::parse(self::BASE) as [$key, $value]) {
            $base[$key] = $value;
        }
        $kept = [];
        foreach ($this->env($question, $globals)->directives() as $key => $value) {
            if ('' !== $value && ($base[$key] ?? null) !== $value) {
                $kept[] = [$key, $value];
            }
        }

        return Directives::format($kept);
    }

    /**
     * @param array<string, float> $globals
     *
     * @throws ScoringException
     */
    private function env(AmcQuestion $question, array &$globals): ScoringEnv
    {
        $env = new ScoringEnv($globals);
        $env->addLevel(self::BASE);
        foreach ($question->strategies as $strategy) {
            $env->addLevel($strategy);
        }

        return $env;
    }

    /**
     * @param list<bool>           $ticked
     * @param array<string, float> $globals
     *
     * @throws ScoringException
     */
    private function compute(AmcQuestion $question, array $ticked, bool $perfect, array &$globals): AmcScore
    {
        $env = $this->env($question, $globals);
        $strategies = $question->answerStrategies;

        // Variables du nombre de cases
        $vars = ['NB' => 0, 'NM' => 0, 'NBC' => 0, 'NMC' => 0];
        $right = 0;
        $tickedCount = 0;
        $tickedIndex = null;
        foreach ($question->correct as $i => $correct) {
            $isTicked = $ticked[$i] ?? false;
            $right += $correct === $isTicked ? 1 : 0;
            if ($isTicked) {
                ++$tickedCount;
                $tickedIndex = $i;
            }
            $kind = $correct ? 'B' : 'M';
            ++$vars['N'.$kind];
            if ($isTicked) {
                ++$vars['N'.$kind.'C'];
            }
        }
        $count = \count($question->correct);
        foreach ($vars + ['N' => $count, 'N_ALL' => $count, 'N_RIGHT' => $right, 'N_TICKED' => $tickedCount, 'NONEOF_TICKED' => 0, 'IMULT' => (int) $question->multiple, 'IS' => (int) !$question->multiple] as $name => $value) {
            $env->setVariable($name, (float) $value);
        }

        // set.X des réponses cochées, puis réglages de variables de la question
        foreach ($question->correct as $i => $correct) {
            if (($ticked[$i] ?? false) && '' !== ($strategies[$i] ?? '')) {
                $env->applyVariables($strategies[$i], $perfect ? ['set', 'setx'] : ['set', 'setx', 'setglobal']);
            }
        }
        $env->applyVariables(null, $perfect ? ['default', 'set', 'setx', 'requires'] : ['default', 'set', 'setx', 'setglobal', 'requires']);

        if ([] !== $env->errors()) {
            return new AmcScore((float) $env->get('e'), AmcScore::INCOHERENT);
        }
        if (0 === $tickedCount) {
            return new AmcScore((float) $env->get('v'), AmcScore::BLANK);
        }
        if (!$perfect && !$question->multiple && $tickedCount > 1) {
            return new AmcScore((float) $env->get('e'), AmcScore::INCOHERENT);
        }
        if (0.0 !== ($env->variable('INVALID') ?? 0.0)) {
            return new AmcScore((float) $env->get('e'), AmcScore::INCOHERENT);
        }

        return $question->multiple
            ? $this->multiple($env, $question, $ticked, $perfect)
            : $this->simple($env, $strategies[(int) $tickedIndex] ?? '', (int) $tickedIndex);
    }

    /**
     * @param list<bool> $ticked
     *
     * @throws ScoringException
     */
    private function multiple(ScoringEnv $env, AmcQuestion $question, array $ticked, bool $perfect): AmcScore
    {
        if (0.0 !== ($env->get('haut') ?? 0.0)) {
            $env->set('d', $this->number((float) $env->get('haut')).'-N');
            if (!$env->has('p')) {
                $env->set('p', '0');
            }
        } elseif (0.0 !== ($env->get('mz') ?? 0.0)) {
            $mz = (float) $env->get('mz');
            $env->set('d', $this->number($mz));
            if (!$env->has('p')) {
                $env->set('p', '0');
            }
            $env->set('b', '0');
            $env->set('m', $this->number(-(abs($mz) + abs((float) $env->get('p')) + 1)));
        }

        $why = AmcScore::NORMAL;
        if ($env->has('formula')) {
            $score = (float) $env->get('formula');
        } else {
            $score = 0.0;
            foreach ($question->correct as $i => $correct) {
                $code = $perfect || $correct === ($ticked[$i] ?? false) ? 'b' : 'm';
                $answerEnv = $env->withAnswer($question->answerStrategies[$i] ?? '');
                $score += (float) $answerEnv->get($code);
                if ($answerEnv->has($code.'force')) {
                    $env->set('force', $this->number((float) $answerEnv->get($code.'force')));
                }
            }
        }

        if ($env->has('force')) {
            return new AmcScore((float) $env->get('force'), AmcScore::FORCED);
        }
        $score += $env->get('d') ?? 0.0;
        $floor = $env->get('p');
        if (null !== $floor && $score < $floor) {
            $score = $floor;
            $why = AmcScore::FLOOR;
        }
        $ceiling = $env->get('P');
        if (null !== $ceiling && $score > $ceiling) {
            $score = $ceiling;
            $why = AmcScore::FLOOR;
        }

        return new AmcScore($score, $why);
    }

    /** @throws ScoringException */
    private function simple(ScoringEnv $env, string $tickedStrategy, int $tickedIndex): AmcScore
    {
        if ($env->has('mz')) {
            $env->set('b', $this->number((float) $env->get('mz')));
        }
        if ($env->has('formula')) {
            return new AmcScore((float) $env->get('formula'));
        }

        $plain = array_values(array_filter(Directives::parse($tickedStrategy), static fn (array $d): bool => Directives::PLAIN === $d[0]));
        if ([] !== $plain) {
            return new AmcScore($env->evaluate($plain[\count($plain) - 1][1]));
        }
        if (($env->get('auto') ?? -1.0) > -1) {
            return new AmcScore($tickedIndex + 1 + (float) $env->get('auto') - 1);
        }

        return new AmcScore((float) $env->get($env->variable('N_RIGHT') === $env->variable('N_ALL') ? 'b' : 'm'));
    }

    private function number(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }
}
