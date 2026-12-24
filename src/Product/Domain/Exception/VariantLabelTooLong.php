<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

use App\Shared\Domain\VariantLabel;

final class VariantLabelTooLong extends InvalidProduct
{
    public function __construct()
    {
        parent::__construct('product.variant_label_too_long', ['max' => VariantLabel::MAX_LABEL_LENGTH]);
    }
}
