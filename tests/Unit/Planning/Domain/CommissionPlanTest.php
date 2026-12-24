<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\CommissionEffort;
use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionSchedule;
use App\Planning\Domain\Exception\EstimateNotInHalfDays;
use App\Planning\Domain\Exception\EstimateOutOfRange;
use App\Planning\Domain\Exception\MarginOutOfRange;
use App\Planning\Domain\PlanningSettings;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class CommissionPlanTest extends TestCase
{
    #[DataProvider('roundings')]
    public function testPlannedDaysAreTheEstimatePlusTheMarginRoundedDownAndNeverBelowIt(int|float $days, int $margin, int|float $planned): void
    {
        self::assertSame($planned, $this->plan($days, $margin, '2026-11-10')->plannedDays());
    }

    /**
     * @return iterable<array{int|float, int, int|float}>
     */
    public static function roundings(): iterable
    {
        foreach ([[0.5, 0.5], [1, 1], [1.5, 2], [2, 2], [3, 4], [5, 7], [10, 14]] as [$days, $planned]) {
            yield "$days at 40" => [$days, 40, $planned];
        }
        foreach ([0.5, 1, 1.5, 2, 3, 5, 10] as $days) {
            yield "$days at 0" => [$days, 0, $days];
        }
        yield 'at the largest margin' => [365, 500, 2190];
    }

    public function testTheEstimateAndTheMarginAreBounded(): void
    {
        foreach ([[0, 40, EstimateOutOfRange::class], [365.5, 40, EstimateOutOfRange::class], [1.2, 40, EstimateNotInHalfDays::class], [1, -1, MarginOutOfRange::class], [1, 501, MarginOutOfRange::class]] as [$days, $margin, $expected]) {
            try {
                $this->plan($days, $margin, '2026-11-10');
                self::fail($expected);
            } catch (\Exception $exception) {
                self::assertInstanceOf($expected, $exception);
            }
        }
        self::assertSame(0, CommissionEffort::margin(0));
    }

    public function testTheWorkspaceMarginIsBounded(): void
    {
        $settings = PlanningSettings::of(TestWorkspace::get());
        self::assertSame(40, $settings->commissionMargin());
        $settings->define([], 3, null, 25);
        self::assertSame(25, $settings->commissionMargin());

        $this->expectException(MarginOutOfRange::class);
        $settings->define([], 3, null, -1);
    }

    public function testWorkSkipsTheRestDayAndAHalfDayTakesHalfADay(): void
    {
        $plan = $this->plan(2.5, 0, '2026-11-08');

        self::assertSame(['2026-11-08' => 2, '2026-11-10' => 2, '2026-11-11' => 1], CommissionSchedule::of([$plan], 1)->daysOf($plan));
        self::assertSame(['2026-11-08' => 2, '2026-11-09' => 2, '2026-11-10' => 1], CommissionSchedule::of([$plan], null)->daysOf($plan));
    }

    public function testTheLaterWorkContinuesAfterTheFirstWhateverTheOrder(): void
    {
        $first = $this->plan(1.5, 0, '2026-11-10');
        $second = $this->plan(1, 0, '2026-11-11', delivery: '2026-11-11');

        foreach ([[$first, $second], [$second, $first]] as $plans) {
            $schedule = CommissionSchedule::of($plans, null);

            self::assertSame(['2026-11-10' => 2, '2026-11-11' => 1], $schedule->daysOf($first));
            self::assertSame(['2026-11-12' => 2], $schedule->daysOf($second));
            self::assertSame(['2026-11-12', '2026-11-12'], [$schedule->startOf($second)->format('Y-m-d'), $schedule->endOf($second)->format('Y-m-d')]);
            self::assertTrue($schedule->endsAfterDelivery($second));
            self::assertFalse($schedule->endsAfterDelivery($first));
        }
    }

    public function testAThirdWorkSharesNoDayWithTheTwoBeforeIt(): void
    {
        $plans = [$this->plan(1, 0, '2026-11-10'), $this->plan(1, 0, '2026-11-10'), $this->plan(1, 0, '2026-11-10')];
        $schedule = CommissionSchedule::of($plans, null);

        self::assertSame(['2026-11-10', '2026-11-11', '2026-11-12'], array_map(static fn (CommissionPlan $plan): string => $schedule->startOf($plan)->format('Y-m-d'), $plans));
    }

    public function testFinishedWorkKeepsTheDaysAlreadyWorkedAndFreesTheOthers(): void
    {
        $finished = $this->plan(3, 0, '2026-11-10');
        $next = $this->plan(1, 0, '2026-11-09', delivery: '2026-11-20');
        $finished->finish(CommissionSchedule::of([$finished], null)->daysOf($finished), BusinessTime::at('2026-11-11 18:00'));
        $schedule = CommissionSchedule::of([$next, $finished], null);

        self::assertTrue($finished->isDone());
        self::assertSame(['2026-11-10' => 2, '2026-11-11' => 2], $schedule->daysOf($finished));
        self::assertSame(['2026-11-09' => 2], $schedule->daysOf($next));
        self::assertFalse($schedule->endsAfterDelivery($next));

        $finished->reopen();
        self::assertSame(['2026-11-10' => 2, '2026-11-11' => 2, '2026-11-12' => 2], CommissionSchedule::of([$finished], null)->daysOf($finished));
    }

    public function testWorkFinishedBeforeItStartsTakesNoDay(): void
    {
        $plan = $this->plan(2, 0, '2026-11-10');
        $plan->finish(['2026-11-10' => 2], BusinessTime::at('2026-11-09'));
        $schedule = CommissionSchedule::of([$plan], null);

        self::assertSame([], $schedule->daysOf($plan));
        self::assertSame(['2026-11-10', '2026-11-10'], [$schedule->startOf($plan)->format('Y-m-d'), $schedule->endOf($plan)->format('Y-m-d')]);
        self::assertSame(0, $schedule->taken()->of(BusinessTime::at('2026-11-10')));
    }

    private function plan(int|float $days, int $margin, string $start, ?string $delivery = null): CommissionPlan
    {
        return CommissionPlan::of(TestWorkspace::get(), new Ulid(), $days, $margin, BusinessTime::at($start), null === $delivery ? null : BusinessTime::at($delivery));
    }
}
