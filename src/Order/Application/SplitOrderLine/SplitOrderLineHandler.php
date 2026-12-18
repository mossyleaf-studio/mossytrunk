<?php

declare(strict_types=1);

namespace App\Order\Application\SplitOrderLine;

use App\Integration\Application\ImportDiscountLabel;
use App\Order\Application\OrderPricing;
use App\Order\Domain\OrderRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Stock\Application\SaleStock;
use Symfony\Component\Uid\Ulid;

final readonly class SplitOrderLineHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderPricing $pricing,
        private SaleStock $stock,
        private ImportDiscountLabel $discountLabel,
        private Transaction $transaction,
        private SalesChannelRepository $channels,
    ) {
    }

    public function __invoke(SplitOrderLine $command): void
    {
        $order = $this->orders->get(Ulid::fromString($command->orderId));
        $line = $order->lineSet()->toIdentify(Ulid::fromString($command->lineId));
        $channel = null === $order->channelId() ? null : $this->channels->get($order->channelId());
        $items = $this->stock->withdraw($order->eventId(), $this->pricing->items($command->lines, $order->placedAt(), $channel));
        $ruleDiscounts = null === $order->eventId() ? [] : $this->pricing->discounts($items, $order->placedAt());

        $order->discounts()->splitLine($line->id(), $items, $ruleDiscounts, $this->discountLabel->of($order->source()), array_map(Ulid::fromString(...), $command->alongWith));
        $this->transaction->saveChanges();
    }
}
