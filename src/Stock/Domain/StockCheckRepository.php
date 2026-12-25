<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use Symfony\Component\Uid\Ulid;

interface StockCheckRepository
{
    public function add(StockCheck $check): void;

    public function get(Ulid $id): StockCheck;

    /**
     * @return list<StockCheck>
     */
    public function ofEvent(Ulid $eventId): array;

    /**
     * @return list<StockCheck>
     */
    public function countingProduct(Ulid $productId): array;

    /**
     * @return list<StockCheck>
     */
    public function withUnexplainedUnits(): array;

    /**
     * @return list<StockCheck>
     */
    public function consumingSupplies(): array;

    /**
     * @param list<Ulid> $productIds
     *
     * @return list<StockCheck>
     */
    public function countingProducts(array $productIds): array;
}
