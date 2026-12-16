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
use App\Domain\Order\ImportedReceipt;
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
            null === $event ? null : new EventReference($event->id(), $event->name(), $event->period()),
            $import->channelAt($event)?->id(),
            $items,
            new ImportedReceipt(
                $import->service,
                $sale->id,
                $sale->reference,
                $sale->placedAt,
                $sale->charged,
                $sale->shipping,
                $sale->paymentMethod,
                $sale->fee,
                null === $import->rules ? [] : $this->pricing->discounts($items, $sale->placedAt, $import->rules),
                $import->discountLabel,
            ),
            $this->charges,
        );
        $this->orders->add($order);
        if (null !== $sale->cancelledAt) {
            $this->cancellations->cancel($order, $sale->cancelledAt);
        }
    }
}
