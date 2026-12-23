<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetUrssafOverview;

use App\Accounting\Application\PeriodTurnover;
use App\Accounting\Domain\DeclarationStatus;
use App\Accounting\Domain\UrssafDeclaration;
use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Money;

final readonly class DeclarationPeriodView
{
    /**
     * @param array<string, int> $payments
     */
    public function __construct(
        public string $key,
        public string $periodicity,
        public int $year,
        public int $index,
        public string $start,
        public string $end,
        public string $deadline,
        public int $turnover,
        public int $orderCount,
        public float $rate,
        public int $contribution,
        public string $status,
        public ?int $declaredTurnover,
        public ?string $declaredAt,
        public array $payments,
    ) {
    }

    public static function of(PeriodTurnover $figures, ContributionRates $rates, ?UrssafDeclaration $declaration, \DateTimeImmutable $today, \DateTimeImmutable $activityStart): self
    {
        $period = $figures->period;

        return new self(
            $period->key(),
            $period->periodicity->value,
            $period->year,
            $period->index,
            $period->start()->format('Y-m-d'),
            $period->end()->format('Y-m-d'),
            $period->deadline()->format('Y-m-d'),
            $figures->turnover->amount(),
            $figures->orderCount,
            $rates->salesPercent(),
            $rates->onSales($figures->turnover)->amount(),
            DeclarationStatus::of($period, $figures->turnover, $declaration, $today, $activityStart)->value,
            $declaration?->turnover()->amount(),
            $declaration?->declaredAt()->format(\DateTimeInterface::ATOM),
            array_map(static fn (Money $turnover): int => $turnover->amount(), $figures->byPayment),
        );
    }
}
