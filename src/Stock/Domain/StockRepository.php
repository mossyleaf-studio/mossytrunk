<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Product\Domain\Product;
use Symfony\Component\Uid\Ulid;

interface StockRepository
{
    public function remove(StockItem $item): void;

    public function for(Product $product, ?string $variant): StockItem;

    /**
     * @param list<array{Product, ?string}> $wanted
     *
     * @return list<StockItem>
     */
    public function forEach(array $wanted): array;

    public function find(Ulid $productId, ?string $variant): ?StockItem;

    /**
     * @return list<StockItem>
     */
    public function ofProduct(Ulid $productId): array;

    /**
     * @param list<Ulid> $productIds
     *
     * @return array<string, list<StockItem>>
     */
    public function ofProducts(array $productIds): array;

    /**
     * @return list<StockItem>
     */
    public function receivedFrom(Ulid $supplierOrderId): array;

    /**
     * @return list<StockItem>
     */
    public function all(): array;

    /**
     * @return array<string, list<StockItem>>
     */
    public function byProduct(): array;
}
