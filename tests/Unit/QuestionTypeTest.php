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
        self::assertSame(QuestionType::Single, QuestionType::tryFrom('u'));
        self::assertSame(QuestionType::Multiple, QuestionType::tryFrom('m'));
        self::assertSame(QuestionType::Open, QuestionType::tryFrom('o'));
        self::assertCount(3, QuestionType::cases());
        self::assertSame('Plusieurs réponses', QuestionType::Multiple->label());
        self::assertFalse(QuestionType::Open->hasAnswers());
    }
}
