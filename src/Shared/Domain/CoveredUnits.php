<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use Symfony\Component\Uid\Ulid;

final readonly class CoveredUnits
{
    public function __construct(
        public Ulid $productId,
        public ?string $variant,
        public int $quantity,
    ) {
    }

    public function isFor(ItemKey $key): bool
    {
        return new ItemKey($this->productId, $this->variant)->equals($key);
    }

    public function movedTo(ItemKey $key): self
    {
        return new self($key->productId, $key->variant, $this->quantity);
    }

    /**
     * @param list<self> $covers
     *
     * @return list<self>
     */
    public static function tally(array $covers): array
    {
        $tallied = [];
        foreach ($covers as $cover) {
            $key = new ItemKey($cover->productId, $cover->variant)->signature();
            $tallied[$key] = new self($cover->productId, $cover->variant, ($tallied[$key]->quantity ?? 0) + $cover->quantity);
        }

        return array_values($tallied);
    }

    /**
     * @return array{productId: string, variant: ?string, quantity: int}
     */
    public function toArray(): array
    {
        return ['productId' => (string) $this->productId, 'variant' => $this->variant, 'quantity' => $this->quantity];
    }

    /**
     * @param array{productId: string, variant: ?string, quantity: int} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Ulid::fromString($data['productId']), $data['variant'], $data['quantity']);
    }
}
