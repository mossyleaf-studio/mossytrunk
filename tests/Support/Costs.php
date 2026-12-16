<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Product\Domain\Product;
use App\Shared\Domain\Money;

final class Costs
{
    public static function bought(Product $product, int $cents): Product
    {
        $product->bought(Money::cents($cents));

        return $product;
    }
}
