<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

interface StockCheckRepository
{
    public function add(StockCheck $check): void;

    public function get(Ulid $id): StockCheck;

    /**
     * @return list<StockCheck>
     */
    public function ofEvent(Ulid $eventId): array;

    public function countedAfter(Ulid $movementId, ItemKey $key): bool;

    /**
     * @return list<StockCheck>
     */
    public function ofItem(ItemKey $key): array;

    /**
     * @return list<StockCheck>
     */
    public function withUnexplainedUnits(): array;

    /**
     * @return list<StockCheck>
     */
    public function consumingSupplies(): array;
}
