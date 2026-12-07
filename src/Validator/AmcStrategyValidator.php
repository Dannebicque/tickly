<?php

declare(strict_types=1);

namespace App\Validator;

use App\Grading\Amc\Directives;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class AmcStrategyValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AmcStrategy) {
            throw new UnexpectedTypeException($constraint, AmcStrategy::class);
        }
        if (null === $value || '' === $value) {
            return;
        }
        if (!\is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }
        foreach (Directives::check($value) as $problem) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ problem }}', $problem)
                ->addViolation();
        }
    }
}
