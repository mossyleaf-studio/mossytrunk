<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;

final readonly class CommissionTotals
{
    public function __construct(
        public int $count,
        public Money $cashed,
    ) {
    }

    public static function zero(): self
    {
        return new self(0, Money::zero());
    }

    public function add(self $other): self
    {
        return new self($this->count + $other->count, $this->cashed->add($other->cashed));
    }
}
