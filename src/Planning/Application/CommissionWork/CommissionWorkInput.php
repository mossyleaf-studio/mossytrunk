<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork;

final readonly class CommissionWorkInput
{
    public function __construct(
        public string $commissionId,
        public float $days,
        public int $margin,
        public \DateTimeImmutable $startDay,
        public ?\DateTimeImmutable $deliveryDay,
    ) {
    }
}
