<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

final class VariantNotInDesign extends InvalidProduct
{
    public function __construct(string $label, string $designName)
    {
        parent::__construct('product.variant_not_in_design', ['variant' => $label, 'design' => $designName]);
    }
}
