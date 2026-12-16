<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

final readonly class EtsyReceipts
{
    /**
     * @param list<array<string, mixed>> $receipts
     * @param list<array<string, mixed>> $entries
     * @param list<array<string, mixed>> $payments
     */
    public function __construct(
        public array $receipts = [],
        public array $entries = [],
        public array $payments = [],
    ) {
    }
}
