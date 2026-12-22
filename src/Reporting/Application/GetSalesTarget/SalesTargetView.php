<?php

declare(strict_types=1);

namespace App\Reporting\Application\GetSalesTarget;

use App\Reporting\Domain\SalesTarget;
use App\Shared\Domain\UrssafContribution;

final readonly class SalesTargetView
{
    public function __construct(
        public int $expenses,
        public int $days,
        public float $urssafRate,
        public float $costRate,
        public ?int $usualPerDay,
        public int $basedOnEvents,
        public ?int $total,
        public ?int $perDay,
        public int $sold,
        public int $daysLeft,
        public ?int $remaining,
        public ?int $remainingPerDay,
    ) {
    }

    public static function of(SalesTarget $target): self
    {
        return new self(
            $target->expenses->amount(),
            $target->days,
            UrssafContribution::GOODS_RATE_BASIS_POINTS / 100,
            $target->costRateBasisPoints / 100,
            $target->usualPerDay?->amount(),
            $target->basedOnEvents,
            $target->total?->amount(),
            $target->perDay?->amount(),
            $target->sold->amount(),
            $target->daysLeft,
            $target->remaining?->amount(),
            $target->remainingPerDay?->amount(),
        );
    }
}
