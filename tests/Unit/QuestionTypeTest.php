<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exam\QuestionType;
use PHPUnit\Framework\TestCase;

final class QuestionTypeTest extends TestCase
{
    public function testCodesMatchTheSubjectJsonModel(): void
    {
        // Mêmes codes que assets/vue/lib/subject.js (TYPE_LABELS)
        self::assertSame(['u', 'm', 'o'], array_map(static fn (QuestionType $t): string => $t->value, QuestionType::cases()));
        self::assertSame('Plusieurs réponses', QuestionType::Multiple->label());
        self::assertFalse(QuestionType::Open->hasAnswers());
    }
}
