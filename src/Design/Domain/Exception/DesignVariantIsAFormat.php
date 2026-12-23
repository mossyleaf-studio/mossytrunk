<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class DesignVariantIsAFormat extends InvalidDesign
{
    public function __construct(string $label, string $category)
    {
        parent::__construct('design.variant_is_a_format', ['variant' => $label, 'category' => $category]);
    }
}
