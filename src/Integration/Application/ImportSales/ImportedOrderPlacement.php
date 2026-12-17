<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Event\Domain\Event;
use App\Integration\Application\ExternalSale;
use App\Order\Application\OrderPricing;
use App\Order\Domain\EventReference;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Reference\Application\ReferenceGenerator;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceSubject;
use App\Stock\Application\StockKeeper;

final readonly class ImportedOrderPlacement
{
    public function __construct(
        private ReportedFeeLabel $feeLabel,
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
        $channel = $import->channelAt($event);
        $order = Order::imported(
            $this->references->next(ReferenceKind::Order, ReferenceSubject::at($sale->placedAt)),
            $import->connection->workspace(),
            null === $event ? null : new EventReference($event->id(), $event->name(), $event->period()),
            $channel?->id(),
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
                $this->feeLabel->of($import->service),
            ),
            $channel?->rates() ?? [],
        );
        $this->orders->add($order);
        if (null !== $sale->cancelledAt) {
            $this->cancellations->cancel($order, $sale->cancelledAt);
        }
    }
}
