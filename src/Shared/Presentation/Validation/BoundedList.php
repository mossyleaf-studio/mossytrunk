<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Validation;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class BoundedList extends Constraint
{
    public string $message = 'list.tooLong';

    /**
     * @param list<Constraint> $then
     */
    public function __construct(public readonly int $max, public readonly array $then = [])
    {
        parent::__construct();
    }
}
