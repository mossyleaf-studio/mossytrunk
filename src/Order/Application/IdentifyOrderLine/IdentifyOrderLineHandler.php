<?php

declare(strict_types=1);

namespace App\Order\Application\IdentifyOrderLine;

use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\StockKeeper;
use Symfony\Component\Uid\Ulid;

final readonly class IdentifyOrderLineHandler
{
    public function __construct(
        private OrderRepository $orders,
        private ProductRepository $products,
        private StockKeeper $stock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(IdentifyOrderLine $command): void
    {
        $order = $this->orders->get(Ulid::fromString($command->orderId));
        $line = $order->lineToIdentify(Ulid::fromString($command->lineId));
        $item = $this->products->get(Ulid::fromString($command->productId))->sellable($command->variant)->at($line->unitPrice());

        $withdrawn = $this->stock->withdraw($order->eventId(), [new OrderedItem($item, $line->quantity())]);

        $order->identifyLine($line->id(), $item, $withdrawn[0]->knownCost(), $withdrawn[0]->explained);
        $this->transaction->commit();
    }
}
