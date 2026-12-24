<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Show;

final readonly class CommissionWorkView
{
    /**
     * @param array{days: int|float, margin: int, plannedDays: int|float, startDay: string, deliveryDay: ?string, start: string, end: string, afterDelivery: bool, done: bool}|null $plan
     */
    public function __construct(
        public ?array $plan,
        public int $defaultMargin,
        public string $defaultStart,
    ) {
    }
}
