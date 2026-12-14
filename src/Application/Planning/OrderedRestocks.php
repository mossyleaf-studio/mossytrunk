<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Planning\PlacedOrder;
use App\Domain\Planning\RestockRepository;
use App\Domain\Purchasing\SupplierOrder;

final readonly class OrderedRestocks
{
    public function __construct(private RestockRepository $restocks)
    {
    }

    public function follow(SupplierOrder $order): void
    {
        $placed = self::placed($order);
        foreach ($this->restocks->linkedTo($order->id()) as $restock) {
            $restock->followOrder($placed);
        }
    }

    public function moveInto(SupplierOrder $absorbed, SupplierOrder $order): void
    {
        $placed = self::placed($order);
        foreach ($this->restocks->linkedTo($absorbed->id()) as $restock) {
            $restock->orderedThrough($placed, $order->supplier()->name());
        }
    }

    private static function placed(SupplierOrder $order): PlacedOrder
    {
        return new PlacedOrder($order->id(), $order->supplier()->id(), $order->orderedOn());
    }
}
