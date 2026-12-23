<?php

declare(strict_types=1);

namespace App\Discount\Domain\Exception;

final class OnlyEligibleFormat extends InvalidDiscountRule
{
    public function __construct(string $ruleName, string $formatName)
    {
        parent::__construct('discount.only_eligible_format', ['rule' => $ruleName, 'format' => $formatName]);
    }
}
