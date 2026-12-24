<?php

declare(strict_types=1);

namespace App\Purchasing\Application\PlaceSupplierOrder;

use App\Planning\Application\OrderRestock\RestockOrdering;
use App\Purchasing\Application\PurchasedItems;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Application\SupplierOrderStock;
use App\Purchasing\Domain\ExchangeRate;
use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Purchasing\Domain\SupplierRepository;
use App\Reference\Application\ReferenceGenerator;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Application\Transaction;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class PlaceSupplierOrderHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private SupplierOrderRepository $orders,
        private PurchasedItems $items,
        private ReferenceGenerator $references,
        private RestockOrdering $restockOrdering,
        private SupplierOrderStock $stock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(SupplierOrderDraft $draft): Ulid
    {
        $draft->requireNoReception();
        $order = SupplierOrder::place($this->references->next(ReferenceKind::SupplierOrder, ReferenceSubject::at(BusinessTime::midnightOfDate($draft->orderedOn))), $this->suppliers->get(Ulid::fromString($draft->supplierId)), $draft->orderedOn, $this->items->of($draft->lines), Money::cents($draft->discountCents), Money::cents($draft->deliveryFeesCents));
        $order->referToSupplierOrder($draft->supplierReference);
        $this->stock->reprice($order, ExchangeRate::of($draft->currency, $draft->exchangeRateMicros));
        $this->orders->add($order);
        if (null !== $draft->restockId) {
            $this->restockOrdering->link($draft->restockId, $order);
        }
        $this->transaction->saveChanges();

        return $order->id();
    }
}
