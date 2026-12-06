<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identification;

use App\Entity\Student;
use App\Entity\StudentList;
use App\Entity\User;
use App\Identification\Identification;
use App\Identification\IdentityMode;
use PHPUnit\Framework\TestCase;

final class IdentificationTest extends TestCase
{
    /** @var array<int, Student> */
    private array $students = [];

    protected function setUp(): void
    {
        $list = new StudentList(new User(), 'Test');
        foreach ([1 => ['Petit', 'Noah', '22134087'], 2 => ['Roux', 'Rose', '22134229'], 3 => ['Durand', 'Gabriel', '22134223'], 4 => ['Martin', 'Léa', null]] as $id => [$last, $first, $number]) {
            $student = $list->addStudent($last, $first, $number);
            (new \ReflectionProperty(Student::class, 'id'))->setValue($student, $id);
            $this->students[$id] = $student;
        }
    }

    public function testNumberReadIdentifiesTheStudent(): void
    {
        $identification = Identification::of([1 => '22134087'], $this->students, []);

        self::assertSame(IdentityMode::Auto, $identification->copies[1]->mode);
        self::assertSame('Petit', $identification->copies[1]->student?->getLastName());
        self::assertSame(1, $identification->copyOf(1));
        self::assertSame([2, 3, 4], array_keys($identification->withoutCopy));
        self::assertSame(0, $identification->pendingCount());
    }

    public function testTwoCopiesWithTheSameNumberAreAConflictWithNearbySuggestions(): void
    {
        $identification = Identification::of([12 => '22134223', 44 => '22134223'], $this->students, []);

        self::assertSame(IdentityMode::Conflict, $identification->copies[44]->mode);
        self::assertSame(IdentityMode::Conflict, $identification->copies[12]->mode);
        // Rose Roux : un chiffre de différence ; Noah Petit, trois chiffres, n'est pas proposé
        self::assertSame([2], array_keys($identification->copies[44]->suggestions));

        // Les plus proches d'abord : Rose Roux (un chiffre), puis Gabriel Durand et Noah Petit (deux)
        $suggestions = Identification::of([1 => '22134289'], $this->students, [])->copies[1]->suggestions;
        self::assertSame(2, array_key_first($suggestions));
        self::assertCount(3, $suggestions);
        self::assertSame(2, $identification->pendingCount());
        self::assertNull($identification->copyOf(3));
    }

    public function testTeacherChoiceSettlesTheConflict(): void
    {
        $identification = Identification::of([12 => '22134223', 44 => '22134223'], $this->students, [44 => 2]);

        self::assertSame(IdentityMode::Auto, $identification->copies[12]->mode);
        self::assertSame(IdentityMode::Manual, $identification->copies[44]->mode);
        self::assertSame('Roux', $identification->copies[44]->student?->getLastName());
        self::assertSame([1, 4], array_keys($identification->withoutCopy));
    }

    public function testUnknownMissingAndIgnoredCopies(): void
    {
        $identification = Identification::of([3 => '99999999', 1 => null, 2 => '22134087'], $this->students, [2 => null]);

        self::assertSame([1, 2, 3], array_keys($identification->copies));
        self::assertSame(IdentityMode::Missing, $identification->copies[1]->mode);
        self::assertSame(IdentityMode::Ignored, $identification->copies[2]->mode);
        self::assertSame(IdentityMode::Unknown, $identification->copies[3]->mode);
        self::assertSame([], $identification->copies[3]->suggestions);
        self::assertSame(2, $identification->pendingCount());
        self::assertCount(4, $identification->withoutCopy);
    }

    public function testChoiceOfAStudentNoLongerInTheListIsIgnored(): void
    {
        $identification = Identification::of([1 => '22134087'], $this->students, [1 => 99]);

        self::assertSame(IdentityMode::Auto, $identification->copies[1]->mode);
    }
}
