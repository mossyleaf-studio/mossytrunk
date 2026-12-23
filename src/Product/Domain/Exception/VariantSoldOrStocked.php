<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class VariantSoldOrStocked extends InvalidProduct
{
    public function __construct(string $label)
    {
        parent::__construct('product.variant_sold_or_stocked', ['variant' => $label]);
    }
}
