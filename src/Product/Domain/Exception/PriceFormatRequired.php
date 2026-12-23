<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class PriceFormatRequired extends InvalidProduct
{
    public function __construct(string $productName)
    {
        parent::__construct('product.price_format_required', ['%product%' => $productName]);
    }
}
