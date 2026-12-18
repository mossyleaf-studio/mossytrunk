<?php

declare(strict_types=1);

namespace App\Purchasing\Application\ReviseSupplierOrder;

use App\Planning\Application\OrderedRestocks;
use App\Purchasing\Application\PurchasedItems;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Application\SupplierOrderStock;
use App\Purchasing\Domain\ExchangeRate;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Purchasing\Domain\SupplierRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class ReviseSupplierOrderHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private SupplierOrderRepository $orders,
        private PurchasedItems $items,
        private SupplierOrderStock $stock,
        private OrderedRestocks $restocks,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $orderId, SupplierOrderDraft $draft): void
    {
        $order = $this->orders->get(Ulid::fromString($orderId));
        $order->revise(
            $this->suppliers->get(Ulid::fromString($draft->supplierId)),
            $draft->orderedOn,
            $this->items->of($draft->lines),
            Money::cents($draft->discountCents),
            Money::cents($draft->deliveryFeesCents),
        );
        $order->referToSupplierOrder($draft->supplierReference);
        if ($order->isReceived() && null !== $draft->receivedOn) {
            $order->redateReception($draft->receivedOn);
        }
        $this->stock->reprice($order, ExchangeRate::of($draft->currency, $draft->exchangeRateMicros));
        $this->restocks->follow($order);
        $this->transaction->saveChanges();
    }
}
