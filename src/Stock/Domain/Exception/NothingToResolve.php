<?php

declare(strict_types=1);

namespace App\Stock\Domain\Exception;

final class NothingToResolve extends InvalidStock
{
    public function __construct()
    {
        parent::__construct('stock.nothing_to_resolve');
    }
}
