<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exam\QuestionType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class QuestionTypeTest extends TestCase
{
    /** Mêmes codes que le modèle JSON de l'éditeur (assets/vue/lib/subject.js, TYPE_LABELS). */
    #[TestWith(['u', 'Une réponse', true])]
    #[TestWith(['m', 'Plusieurs réponses', true])]
    #[TestWith(['o', 'Réponse rédigée', false])]
    public function testCodesMatchTheSubjectJsonModel(string $code, string $label, bool $hasAnswers): void
    {
        $type = QuestionType::from($code);

        self::assertSame($label, $type->label());
        self::assertSame($hasAnswers, $type->hasAnswers());
    }
}
