<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use Symfony\Component\Uid\Ulid;

interface VariantHistory
{
    /**
     * @param list<Ulid> $productIds
     */
    public function holds(array $productIds, string $option, bool $aloneIsFormat = false): bool;
}
