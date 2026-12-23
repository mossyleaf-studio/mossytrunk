<?php

declare(strict_types=1);

namespace App\Discount\Domain\Exception;

final class OnlyEligibleCategory extends InvalidDiscountRule
{
    public function __construct(string $ruleName, string $categoryName)
    {
        parent::__construct('discount.only_eligible_category', ['rule' => $ruleName, 'category' => $categoryName]);
    }
}
