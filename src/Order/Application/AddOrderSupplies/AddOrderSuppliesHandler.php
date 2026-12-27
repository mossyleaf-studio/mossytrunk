<?php

declare(strict_types=1);

namespace App\Order\Application\AddOrderSupplies;

use App\Order\Application\RequestedLine;
use App\Order\Domain\Exception\OrdersOnSeveralChannels;
use App\Order\Domain\Exception\SupplyNotOnChannel;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\SaleStock;
use Symfony\Component\Uid\Ulid;

final readonly class AddOrderSuppliesHandler
{
    public function __construct(
        private OrderRepository $orders,
        private ProductRepository $products,
        private SaleStock $stock,
        private Transaction $transaction,
        private SalesChannelRepository $channels,
    ) {
    }

    public function __invoke(AddOrderSupplies $command): int
    {
        $orders = $this->orders->getMany(array_map(Ulid::fromString(...), array_values(array_unique($command->orderIds))));
        $this->assertOneChannel($orders);
        $supplies = array_map(fn (RequestedLine $line): OrderedItem => new OrderedItem($this->products->get(Ulid::fromString($line->productId))->sellable($line->variant), $line->quantity), $command->supplies);

        $checks = [];
        foreach ($orders as $order) {
            $checks[(string) $order->eventId()] ??= $this->stock->checksAt($order->eventId());
            $channel = null === $order->channelId() ? null : $this->channels->get($order->channelId());
            foreach ($this->stock->withdraw($order->eventId(), $supplies, $checks[(string) $order->eventId()]) as $used) {
                $productId = $used->item->productId;
                if (null === $channel || null === $productId || !$channel->offers($productId)) {
                    throw new SupplyNotOnChannel($used->item->label(), $order->reference());
                }
                $order->supplySet()->add($used->item, $used->quantity, $used->cost());
            }
        }
        $this->transaction->saveChanges();

        return \count($orders);
    }

    /**
     * @param list<Order> $orders
     */
    private function assertOneChannel(array $orders): void
    {
        $channels = array_unique(array_map(static fn (Order $order): string => null === $order->channelId() ? '' : (string) $order->channelId(), $orders));
        if (\count($channels) > 1) {
            throw new OrdersOnSeveralChannels();
        }
    }
}
