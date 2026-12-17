<?php

declare(strict_types=1);

namespace App\Tests\Unit\Purchasing\Domain;

use App\Product\Domain\Product;
use App\Purchasing\Domain\Exception\SupplierOrderAlreadyReceived;
use App\Purchasing\Domain\PurchasedItem;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierOrderRemoval;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class SupplierOrderRemovalTest extends TestCase
{
    public function testAnOrderedOrderIsRemoved(): void
    {
        $order = $this->order();
        $orders = $this->createMock(SupplierOrderRepository::class);
        $orders->expects(self::once())->method('remove')->with($order);

        (new SupplierOrderRemoval($orders))->remove($order);
    }

    public function testAReceivedOrderIsKept(): void
    {
        $order = $this->order();
        $order->receive([(string) $order->lines()[0]->id() => 10], new \DateTimeImmutable('2026-09-10'));
        $orders = $this->createMock(SupplierOrderRepository::class);
        $orders->expects(self::never())->method('remove');

        $this->expectExceptionObject(new SupplierOrderAlreadyReceived('CMF-1'));

        (new SupplierOrderRemoval($orders))->remove($order);
    }

    private function order(): SupplierOrder
    {
        $sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        return SupplierOrder::place('CMF-1', Supplier::create(TestWorkspace::get(), 'Imprimerie du Lac', 'contact@lac.test'), new \DateTimeImmutable('2026-09-01'), [
            new PurchasedItem($sticker->sellable(null), 10, Money::cents(2_000)),
        ]);
    }
}
