<?php

declare(strict_types=1);

namespace App\Order\Application\ListOrders;

use App\Order\Domain\ImportedSale;
use App\Order\Domain\Order;
use App\Shared\Domain\BusinessTime;

final readonly class OrderSummaryView
{
    /**
     * @param list<string> $externalReferences
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $placedAt,
        public ?string $eventId,
        public ?string $eventName,
        public int $itemCount,
        public int $subtotal,
        public int $discountTotal,
        public int $total,
        public string $source,
        public string $sourceLabel,
        public ?string $paymentMethod,
        public array $externalReferences,
        public ?string $refundedAt,
        public int $unidentifiedLines,
        public ?string $channelId,
        public ?string $channelName,
        public int $profit,
        public int $unknownCosts,
        public ?string $note,
        public bool $cancelled = false,
    ) {
    }

    public static function fromOrder(Order $order, string $sourceLabel, ?string $channelName = null, ?string $eventName = null): self
    {
        return new self(
            (string) $order->id(),
            $order->reference(),
            BusinessTime::atom($order->placedAt()),
            null === $order->eventId() ? null : (string) $order->eventId(),
            $eventName,
            $order->lineSet()->itemCount(),
            $order->figures()->subtotal()->amount(),
            $order->figures()->discountTotal()->amount(),
            $order->figures()->total()->amount(),
            $order->source(),
            $sourceLabel,
            $order->paymentMethod()?->value,
            array_map(static fn (ImportedSale $sale): string => $sale->reference(), $order->importedSet()->items()),
            null === $order->lifecycle()->refundedAt() ? null : BusinessTime::atom($order->lifecycle()->refundedAt()),
            $order->lineSet()->unidentified(),
            null === $order->channelId() ? null : (string) $order->channelId(),
            $channelName,
            $order->figures()->profit()->amount(),
            $order->lineSet()->unknownCosts(),
            $order->note(),
            $order->lifecycle()->isCancelled(),
        );
    }
}
