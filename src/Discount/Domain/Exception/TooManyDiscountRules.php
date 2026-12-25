<?php

declare(strict_types=1);

namespace App\Discount\Domain\Exception;

final class TooManyDiscountRules extends InvalidDiscountRule
{
    public function __construct(int $maximum)
    {
        parent::__construct('discount.too_many_rules', ['limit' => $maximum]);
    }
}
