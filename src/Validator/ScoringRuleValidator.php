<?php

declare(strict_types=1);

namespace App\Validator;

use App\Grading\Rules\RuleSet;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class ScoringRuleValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ScoringRule) {
            throw new UnexpectedTypeException($constraint, ScoringRule::class);
        }
        if (null === $value || '' === $value) {
            return;
        }
        if (!\is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }
        foreach (RuleSet::problems($value) as $problem) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ problem }}', $problem)
                ->addViolation();
        }
    }
}
