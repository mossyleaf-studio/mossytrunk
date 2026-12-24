<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Shared\Domain\VariantSide;
use Symfony\Component\Uid\Ulid;

interface VariantRelabelling
{
    /**
     * @param list<Ulid> $productIds
     */
    public function relabel(array $productIds, string $from, string $to, VariantSide $side): void;

    /**
     * @param list<Ulid> $productIds
     */
    public function relabelCombinedOption(array $productIds, string $from, string $to): void;

    public function move(Ulid $productId, ?string $from, string $to): void;
}
