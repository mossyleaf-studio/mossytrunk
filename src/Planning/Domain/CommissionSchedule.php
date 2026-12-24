<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Shared\Domain\BusinessTime;

final readonly class CommissionSchedule
{
    /**
     * @param list<CommissionPlan>              $plans
     * @param array<string, array<string, int>> $days  half days by day, by commission
     * @param array<string, int>                $taken
     */
    private function __construct(private array $plans, private array $days, private array $taken)
    {
    }

    /**
     * @param list<CommissionPlan> $plans
     */
    public static function of(array $plans, ?int $restDay): self
    {
        usort($plans, static fn (CommissionPlan $a, CommissionPlan $b): int => [!$a->isDone(), BusinessTime::day($a->startDay()), $a->id()] <=> [!$b->isDone(), BusinessTime::day($b->startDay()), $b->id()]);
        $days = [];
        $taken = [];
        foreach ($plans as $plan) {
            $own = $plan->workedDays() ?? self::freeDays($plan, $restDay, $taken);
            $days[(string) $plan->commissionId()] = $own;
            $taken += $own;
        }

        return new self($plans, $days, $taken);
    }

    /**
     * @return list<CommissionPlan>
     */
    public function plans(): array
    {
        return $this->plans;
    }

    /**
     * @return array<string, int>
     */
    public function daysOf(CommissionPlan $plan): array
    {
        return $this->days[(string) $plan->commissionId()] ?? [];
    }

    public function startOf(CommissionPlan $plan): \DateTimeImmutable
    {
        $first = array_key_first($this->daysOf($plan));

        return null === $first ? $plan->startDay() : BusinessTime::at($first);
    }

    public function endOf(CommissionPlan $plan): \DateTimeImmutable
    {
        $last = array_key_last($this->daysOf($plan));

        return null === $last ? $plan->startDay() : BusinessTime::at($last);
    }

    public function endsAfterDelivery(CommissionPlan $plan): bool
    {
        $delivery = $plan->deliveryDay();

        return null !== $delivery && BusinessTime::day($this->endOf($plan)) > BusinessTime::day($delivery);
    }

    public function taken(): TakenDays
    {
        return new TakenDays($this->taken);
    }

    /**
     * @param array<string, int> $taken
     *
     * @return array<string, int>
     */
    private static function freeDays(CommissionPlan $plan, ?int $restDay, array $taken): array
    {
        $left = $plan->plannedHalves();
        $days = [];
        for ($walked = 1, $day = BusinessTime::midnightOfDate($plan->startDay()); $left > 0; ++$walked, $day = $day->modify('+1 day')) {
            SearchBound::check($walked, SearchBound::DAYS);
            $key = $day->format('Y-m-d');
            if ((int) $day->format('N') !== $restDay && !isset($taken[$key])) {
                $days[$key] = min(2, $left);
                $left -= $days[$key];
            }
        }

        return $days;
    }
}
