<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Symfony\Component\Uid\Ulid;

enum TargetKind: string
{
    case Product = 'product';
    case Category = 'category';
    case Format = 'format';

    /**
     * @return \Closure(ConditionTarget): bool
     */
    public function on(Ulid $id): \Closure
    {
        return fn (ConditionTarget $target): bool => $this->value === $target->kind() && $target->subjectId()->equals($id);
    }
}
