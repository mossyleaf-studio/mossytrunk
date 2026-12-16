<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class ProductReferenceTooLong extends InvalidProduct
{
    public function __construct(int $maxLength)
    {
        parent::__construct('product.reference_too_long', ['max' => $maxLength]);
    }
}
