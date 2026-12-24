<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class VariantControlCharacter extends DomainException
{
    public function __construct()
    {
        parent::__construct('product.variant_control_character');
    }
}
