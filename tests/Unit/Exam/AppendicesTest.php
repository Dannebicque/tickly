<?php

declare(strict_types=1);

namespace App\Tests\Unit\Exam;

use App\Entity\Exam;
use App\Entity\User;
use App\Exam\Appendices;
use App\Exam\InvalidSubjectException;
use App\Exam\SubjectMapper;
use PHPUnit\Framework\TestCase;

final class AppendicesTest extends TestCase
{
    private static function exam(): Exam
    {
        $exam = new Exam(new User(), 'Annexes');
        (new SubjectMapper())->replace($exam, [
            ['k' => 'q', 'ty' => 'u', 'p' => 1, 'e' => 'D\'après [annexe:programme], puis [annexe:inconnue]', 'g' => false, 'a' => [['t' => 'Voir [annexe:carte]', 'ok' => true]]],
            ['k' => 'ann', 'id' => 'programme', 't' => 'Programme', 'x' => "Ligne 1\nLigne 2"],
            ['k' => 'ann', 'id' => 'carte', 't' => '', 'x' => 'Carte'],
        ]);

        return $exam;
    }

    public function testAppendicesAreLetteredInOrder(): void
    {
        $exam = self::exam();
        self::assertSame(['programme' => 'A', 'carte' => 'B'], Appendices::letters($exam));
        self::assertSame(['A', 'Z', 'AA', 'AB'], array_map(Appendices::letter(...), [0, 25, 26, 27]));
        self::assertSame(['La question 1 renvoie à l\'annexe « inconnue », qui n\'existe pas.'], Appendices::problems($exam));
    }

    public function testSubjectMapperKeepsAppendices(): void
    {
        $mapper = new SubjectMapper();
        self::assertSame(['k' => 'ann', 'id' => 'programme', 't' => 'Programme', 'x' => "Ligne 1\nLigne 2"], $mapper->toArray(self::exam())[1]);
    }

    public function testKeysAreCheckedAndUnique(): void
    {
        $mapper = new SubjectMapper();
        try {
            $mapper->replace(new Exam(new User(), 'x'), [['k' => 'ann', 'id' => 'Pas Valide', 't' => '', 'x' => '']]);
            self::fail('Clé invalide acceptée.');
        } catch (InvalidSubjectException $e) {
            self::assertStringContainsString('minuscules', $e->getMessage());
        }
        $this->expectExceptionMessage('même clé');
        $mapper->replace(new Exam(new User(), 'x'), [['k' => 'ann', 'id' => 'a', 't' => '', 'x' => ''], ['k' => 'ann', 'id' => 'a', 't' => '', 'x' => '']]);
    }

    public function testKeyFromTitle(): void
    {
        self::assertSame('programme-officiel-maths', Appendices::key('Programme officiel — Maths !'));
        self::assertSame('annexe-2', Appendices::freeKey([['k' => 'ann', 'id' => 'annexe']], ''));
    }
}
