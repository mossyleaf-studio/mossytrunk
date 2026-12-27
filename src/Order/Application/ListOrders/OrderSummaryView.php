<?php

declare(strict_types=1);

namespace App\Order\Application\ListOrders;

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
}
