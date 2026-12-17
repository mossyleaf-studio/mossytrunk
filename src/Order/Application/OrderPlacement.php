<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Discount\Domain\DiscountRule;
use App\Event\Domain\Event;
use App\Identity\Domain\Workspace;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Reference\Application\ReferenceGenerator;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceSubject;
use App\Sales\Domain\SalesChannel;
use App\Stock\Application\StockKeeper;
use App\Stock\Domain\StockCheck;

final readonly class OrderPlacement
{
    public function __construct(
        private OrderPricing $pricing,
        private StockKeeper $stock,
        private ReferenceGenerator $references,
    ) {
    }

    public function manual(PlaceOrder $command, SalesChannel $channel, ?Event $event): Order
    {
        $items = $this->stock->withdraw($event?->id(), $this->pricing->items($command->lines, $command->placedAt, $channel));
        $reference = $this->references->next(ReferenceKind::Order, ReferenceSubject::at($command->placedAt));
        $basket = new Basket($items, $this->pricing->discounts($items, $command->placedAt, null, $command->discountRuleIds));
        $order = null === $event
            ? Order::placeOn($reference, $channel->id(), $channel->workspace(), $command->placedAt, $basket, $channel->rates())
            : Order::place($reference, $event->workspace(), self::reference($event), $command->placedAt, $basket, $channel->id(), $channel->rates());
        $order->annotate($command->note);

        return $order;
    }

    /**
     * @param list<OrderedItem>       $items
     * @param list<StockCheck>        $checks
     * @param list<DiscountRule>|null $rules
     */
    public function imported(Workspace $workspace, ?Event $event, ?SalesChannel $channel, array $items, array $checks, ImportedReceipt $receipt, ?array $rules): Order
    {
        $items = $this->stock->withdraw($event?->id(), $items, $checks);
        $reference = $this->references->next(ReferenceKind::Order, ReferenceSubject::at($receipt->placedAt));
        if (null !== $rules) {
            $receipt = $receipt->discounting($this->pricing->discounts($items, $receipt->placedAt, $rules));
        }

        return Order::imported($reference, $workspace, null === $event ? null : self::reference($event), $channel?->id(), $items, $receipt, $channel?->rates() ?? []);
    }

    private static function reference(Event $event): EventReference
    {
        return new EventReference($event->id(), $event->name(), $event->period());
    }
}
