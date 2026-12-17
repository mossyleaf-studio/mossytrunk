<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Event\Domain\Event;
use App\Integration\Application\ExternalSale;
use App\Order\Application\OrderPlacement;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;

final readonly class ImportedOrderPlacement
{
    public function __construct(
        private ReportedFeeLabel $feeLabel,
        private OrderRepository $orders,
        private OrderPlacement $placement,
        private SaleCancellations $cancellations,
    ) {
    }

    /**
     * @param list<OrderedItem> $items
     */
    public function place(ExternalSale $sale, ?Event $event, array $items, SalesImport $import): void
    {
        $order = $this->placement->imported(
            $import->connection->workspace(),
            $event,
            $import->channelAt($event),
            $items,
            $import->checksAt($event),
            new ImportedReceipt(
                $import->service,
                $sale->id,
                $sale->reference,
                $sale->placedAt,
                $sale->charged,
                $sale->shipping,
                $sale->paymentMethod,
                $sale->fee,
                [],
                $import->discountLabel,
                $this->feeLabel->of($import->service),
            ),
            $import->rules,
        );
        $this->orders->add($order);
        if (null !== $sale->cancelledAt) {
            $this->cancellations->cancel($order, $sale->cancelledAt);
        }
    }
}
