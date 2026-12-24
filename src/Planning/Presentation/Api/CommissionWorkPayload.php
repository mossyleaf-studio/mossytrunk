<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Planning\Application\CommissionWork\CommissionWorkInput;

final readonly class CommissionWorkPayload
{
    public function __construct(
        public float $days,
        public int $margin,
        public \DateTimeImmutable $startDay,
        public ?\DateTimeImmutable $deliveryDay = null,
    ) {
    }

    public function toInput(string $commissionId): CommissionWorkInput
    {
        return new CommissionWorkInput($commissionId, $this->days, $this->margin, $this->startDay, $this->deliveryDay);
    }
}
