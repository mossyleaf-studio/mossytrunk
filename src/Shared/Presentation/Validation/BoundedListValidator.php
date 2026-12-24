<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Validation;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class BoundedListValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof BoundedList) {
            throw new UnexpectedTypeException($constraint, BoundedList::class);
        }
        if (!\is_array($value)) {
            return;
        }
        if (\count($value) > $constraint->max) {
            $this->context->buildViolation($constraint->message)->setParameter('{{ limit }}', (string) $constraint->max)->addViolation();

            return;
        }
        $this->context->getValidator()->inContext($this->context)->validate($value, $constraint->then ?: null, $this->context->getGroup());
    }
}
