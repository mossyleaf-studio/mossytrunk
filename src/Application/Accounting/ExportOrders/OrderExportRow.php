<?php

declare(strict_types=1);

namespace App\Application\Accounting\ExportOrders;

use App\Domain\Order\PaymentMethod;
use App\Domain\Shared\Money;

final readonly class OrderExportRow
{
    public function __construct(
        public string $reference,
        public string $externalReferences,
        public \DateTimeImmutable $placedAt,
        public string $source,
        public ?string $eventName,
        public ?PaymentMethod $paymentMethod,
        public int $items,
        public string $detail,
        public Money $subtotal,
        public Money $discounts,
        public Money $shipping,
        public Money $total,
        public Money $cost,
        public Money $supplies,
        public Money $channelCosts,
        public Money $margin,
    ) {
    }
}
