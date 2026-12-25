<?php

declare(strict_types=1);

namespace App\Discount\Domain\Exception;

final class TooManyDiscountTargets extends InvalidDiscountRule
{
    public function __construct(int $maximum)
    {
        parent::__construct('discount.too_many_targets', ['limit' => $maximum]);
    }
}
