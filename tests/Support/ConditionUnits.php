<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Discount\Domain\BasketIndex;
use App\Discount\Domain\BasketLine;
use App\Discount\Domain\DiscountCondition;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final class ConditionUnits
{
    public static function matches(DiscountCondition $condition, Ulid $productId, Ulid $categoryId, ?string $variant): bool
    {
        return [] !== new BasketIndex([new BasketLine($productId, Money::cents(1), 1, $categoryId, $variant)])->matching($condition);
    }
}
