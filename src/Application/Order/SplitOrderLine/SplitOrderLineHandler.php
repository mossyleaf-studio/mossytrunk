<?php

declare(strict_types=1);

namespace App\Application\Order\SplitOrderLine;

use App\Application\Integration\Connectors;
use App\Application\Order\OrderPricing;
use App\Application\Stock\StockKeeper;
use App\Application\Transaction;
use App\Application\Translator;
use App\Domain\Order\OrderRepository;
use App\Domain\Sales\SalesChannelRepository;
use Symfony\Component\Uid\Ulid;

final readonly class SplitOrderLineHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderPricing $pricing,
        private StockKeeper $stock,
        private Connectors $connectors,
        private Translator $translator,
        private Transaction $transaction,
        private SalesChannelRepository $channels,
    ) {
    }

    public function __invoke(SplitOrderLine $command): void
    {
        $order = $this->orders->get(Ulid::fromString($command->orderId));
        $line = $order->lineToIdentify(Ulid::fromString($command->lineId));
        $channel = null === $order->channelId() ? null : $this->channels->get($order->channelId());
        $items = $this->stock->withdraw($order->event()?->id(), $this->pricing->items($command->lines, $order->placedAt(), $channel));
        $ruleDiscounts = null === $order->event() ? [] : $this->pricing->discounts($items, $order->placedAt());
        $service = $this->connectors->get($order->source())->describe()->label;

        $order->splitLine($line->id(), $items, $ruleDiscounts, $this->translator->trans('import.discount', ['service' => $service]), array_map(Ulid::fromString(...), $command->alongWith));
        $this->transaction->commit();
    }
}
