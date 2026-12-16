<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalSale;
use App\Application\Order\OrderCharges;
use App\Application\Order\OrderPricing;
use App\Application\Reference\ReferenceGenerator;
use App\Application\Stock\StockKeeper;
use App\Domain\Event\Event;
use App\Domain\Order\EventReference;
use App\Domain\Order\Order;
use App\Domain\Order\OrderedItem;
use App\Domain\Order\OrderRepository;
use App\Domain\Reference\ReferenceKind;
use App\Domain\Reference\ReferenceSubject;

final readonly class ImportedOrderPlacement
{
    public function __construct(
        private OrderCharges $charges,
        private OrderRepository $orders,
        private OrderPricing $pricing,
        private StockKeeper $stock,
        private ReferenceGenerator $references,
        private SaleCancellations $cancellations,
    ) {
    }

    /**
     * @param list<OrderedItem> $items
     */
    public function place(ExternalSale $sale, ?Event $event, array $items, SalesImport $import): void
    {
        $items = $this->stock->withdraw($event?->id(), $items, $import->checksAt($event));
        $order = Order::imported(
            $this->references->next(ReferenceKind::Order, ReferenceSubject::at($sale->placedAt)),
            $import->connection->workspace(),
            $import->service,
            $sale->id,
            $sale->reference,
            null === $event ? null : new EventReference($event->id(), $event->name(), $event->period()),
            $sale->placedAt,
            $items,
            $sale->charged,
            $sale->shipping,
            $sale->paymentMethod,
            null === $import->rules ? [] : $this->pricing->discounts($items, $sale->placedAt, $import->rules),
            $import->discountLabel,
            $import->channelAt($event)?->id(),
        );
        if (null !== $sale->fee) {
            $order->settleSaleFee($import->service, $sale->id, $sale->fee);
        }
        $this->charges->charge($order);
        $this->orders->add($order);
        if (null !== $sale->cancelledAt) {
            $this->cancellations->cancel($order, $sale->cancelledAt);
        }
    }
}
