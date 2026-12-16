<?php

declare(strict_types=1);

namespace App\Reporting\Domain\Analysis;

final readonly class SellingDay
{
    public function __construct(
        public string $day,
        public int $orders,
        public ?SoldEvent $event,
    ) {
    }
}
