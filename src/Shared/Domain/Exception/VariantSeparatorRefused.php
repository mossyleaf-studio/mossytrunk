<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class VariantSeparatorRefused extends DomainException
{
    public function __construct(string $label)
    {
        parent::__construct('product.variant_separator', ['variant' => $label]);
    }
}
