<?php

declare(strict_types=1);

namespace App\Planning\Application\OrderRestock;

use App\Planning\Domain\PlacedOrder;
use App\Planning\Domain\RestockRepository;
use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierRepository;
use Symfony\Component\Uid\Ulid;

final readonly class RestockOrdering
{
    public function __construct(
        private RestockRepository $restocks,
        private SupplierRepository $suppliers,
    ) {
    }

    public function link(string $restockId, SupplierOrder $order): void
    {
        $restock = $this->restocks->get(Ulid::fromString($restockId));
        $restock->orderedThrough(
            new PlacedOrder($order->id(), $order->supplier()->id(), $order->orderedOn()),
            $this->suppliers->get($restock->supplierId())->name(),
        );
    }
}
