<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use Symfony\Component\Uid\Ulid;

final class VariantMoves
{
    /** @var array<string, array{?string, string, non-empty-list<Ulid>}> */
    private array $moves = [];

    public function add(Ulid $productId, ?string $from, string $to): void
    {
        $key = serialize([$from, $to]);
        $this->moves[$key] = [$from, $to, [...$this->moves[$key][2] ?? [], $productId]];
    }

    public function applyWith(VariantRelabelling $relabelling): void
    {
        foreach ($this->moves as [$from, $to, $productIds]) {
            $relabelling->move($productIds, $from, $to);
        }
    }
}
