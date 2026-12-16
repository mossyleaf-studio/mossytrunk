<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class EmptyVariant extends DomainException
{
    public function __construct()
    {
        parent::__construct('product.empty_variant');
    }
}
