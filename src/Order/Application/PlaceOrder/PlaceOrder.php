<?php

declare(strict_types=1);

namespace App\Order\Application\PlaceOrder;

use App\Order\Application\RequestedLine;

final readonly class PlaceOrder
{
    /**
     * @param list<RequestedLine> $lines
     * @param list<string>        $discountRuleIds
     */
    public function __construct(
        public \DateTimeImmutable $placedAt,
        public array $lines,
        public array $discountRuleIds = [],
        public ?string $note = null,
        public ?string $channelId = null,
        public ?string $eventId = null,
    ) {
    }
}
