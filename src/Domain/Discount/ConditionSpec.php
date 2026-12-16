<?php

declare(strict_types=1);

namespace App\Domain\Discount;

final readonly class ConditionSpec
{
    /**
     * @param list<TargetSpec> $targets
     */
    public function __construct(
        public int $quantity,
        public array $targets,
    ) {
    }
}
