<?php

declare(strict_types=1);

namespace App\Tests\Unit\Event\Domain;

use App\Event\Domain\Event;
use App\Event\Domain\EventAssessment;
use App\Event\Domain\EventTerms;
use App\Event\Domain\EventTiming;
use App\Event\Domain\Exception\EmptyEventLocation;
use App\Event\Domain\Exception\EmptyEventName;
use App\Event\Domain\Exception\EmptyExpenseLabel;
use App\Event\Domain\Exception\NegativeEventFigure;
use App\Event\Domain\Exception\ReschedulingStrandsExpense;
use App\Event\Domain\Exception\SharingEndsBeforeEvent;
use App\Event\Domain\Exception\TooFewSharingEvents;
use App\Event\Domain\Exception\UnknownDonation;
use App\Event\Domain\Exception\UnknownExpense;
use App\Event\Domain\ExpenseShares;
use App\Event\Domain\ExpenseSpread;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Exception\NonPositiveAmount;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class EventTest extends TestCase
{
    public function testTimingRelativeToToday(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $paris = new \DateTimeZone('Europe/Paris');

        self::assertSame(EventTiming::Upcoming, $event->timingOn(new \DateTimeImmutable('2026-07-08 23:59', $paris)));
        self::assertSame(EventTiming::Ongoing, $event->timingOn(new \DateTimeImmutable('2026-07-09 00:00', $paris)));
        self::assertSame(EventTiming::Ongoing, $event->timingOn(new \DateTimeImmutable('2026-07-12 23:59', $paris)));
        self::assertSame(EventTiming::Past, $event->timingOn(new \DateTimeImmutable('2026-07-13 00:00', $paris)));
        self::assertSame(EventTiming::Past, $event->timingOn(new \DateTimeImmutable('2026-07-12T22:30:00+00:00')));
    }

    public function testExpensesAreSummedAndRemovable(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $stand = $event->addExpense('Stand', Money::cents(30_000), TestMoment::get());
        $event->addExpense('Train', Money::cents(8_950), TestMoment::get());

        self::assertSame(38_950, ExpenseShares::among([$event])->totalOf($event)->amount());

        $event->removeExpense($stand->id());
        self::assertSame(8_950, ExpenseShares::among([$event])->totalOf($event)->amount());
        self::assertCount(1, $event->expenses());
    }

    public function testDonationsAreSummedAndRemovable(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $box = $event->receiveDonation('Boîte à dons', Money::cents(2_500), TestMoment::get());
        $event->receiveDonation('  ', Money::cents(500), TestMoment::get());

        self::assertSame(3_000, $event->donationsTotal()->amount());
        self::assertNull($event->donations()[1]->label());

        $event->removeDonation($box->id());
        self::assertSame(500, $event->donationsTotal()->amount());

        $this->expectException(UnknownDonation::class);
        $event->removeDonation($box->id());
    }

    public function testANewEventHasPriorityZeroAndNothingElse(): void
    {
        $assessment = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period())->assessment();

        self::assertSame([0, null, null], [$assessment->priority, $assessment->attendance, $assessment->notes]);
    }

    #[TestWith([-1, null])]
    #[TestWith([0, -1])]
    public function testThePriorityAndTheAttendanceAreNotNegative(int $priority, ?int $attendance): void
    {
        $this->expectException(NegativeEventFigure::class);

        EventAssessment::of($priority, $attendance);
    }

    public function testADonationIsPositive(): void
    {
        $this->expectException(NonPositiveAmount::class);

        Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period())->receiveDonation(null, Money::zero(), TestMoment::get());
    }

    public function testExpenseCanBeRevisedWithTheSameRules(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $stand = $event->addExpense('Stand', Money::cents(30_000), TestMoment::get());

        $event->reviseExpense($stand->id(), 'Stand (angle)', Money::cents(32_000));
        self::assertSame('Stand (angle)', $event->expenses()[0]->label());
        self::assertSame(32_000, ExpenseShares::among([$event])->totalOf($event)->amount());

        $this->expectException(NonPositiveAmount::class);
        $event->reviseExpense($stand->id(), 'Stand', Money::zero());
    }

    public function testASharedExpenseIsSplitBetweenItsEventAndTheFollowingOnes(): void
    {
        $first = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $before = Event::schedule(TestWorkspace::get(), 'Marché', 'Lyon', DateRange::fromDates(new \DateTimeImmutable('2026-06-01'), new \DateTimeImmutable('2026-06-01')));
        $first->addExpense('Nappe', Money::cents(10_000), TestMoment::get(), ExpenseSpread::of(3, null));
        self::assertSame(10_000, ExpenseShares::among([$first, $before])->totalOf($first)->amount());

        $second = Event::schedule(TestWorkspace::get(), 'Salon', 'Lyon', DateRange::fromDates(new \DateTimeImmutable('2026-08-01'), new \DateTimeImmutable('2026-08-01')));
        $third = Event::schedule(TestWorkspace::get(), 'Salon', 'Paris', DateRange::fromDates(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2026-09-01')));
        $fourth = Event::schedule(TestWorkspace::get(), 'Salon', 'Nantes', DateRange::fromDates(new \DateTimeImmutable('2026-10-01'), new \DateTimeImmutable('2026-10-01')));
        $shares = ExpenseShares::among([$fourth, $third, $second, $first, $before]);

        self::assertSame([3_334, 3_333, 3_333, 0, 0], array_map(static fn (Event $event): int => $shares->totalOf($event)->amount(), [$first, $second, $third, $fourth, $before]));
        self::assertSame(3, $shares->of($second)[0]->sharedBy);
    }

    public function testEventsStartingTogetherShareAnExpenseWhateverTheirInputOrder(): void
    {
        $a = Event::schedule(TestWorkspace::get(), 'Salon', 'Lyon', self::period());
        $b = Event::schedule(TestWorkspace::get(), 'Salon', 'Paris', self::period());
        $a->addExpense('Nappe', Money::cents(10_000), TestMoment::get(), ExpenseSpread::of(2, null));

        foreach ([[$a, $b], [$b, $a]] as $events) {
            $shares = ExpenseShares::among($events);
            self::assertSame([5_000, 5_000], array_map(static fn (Event $event): int => $shares->totalOf($event)->amount(), [$a, $b]));
        }
    }

    public function testASharedExpenseStopsAtItsEndDate(): void
    {
        $first = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $second = Event::schedule(TestWorkspace::get(), 'Salon', 'Lyon', DateRange::fromDates(new \DateTimeImmutable('2026-12-31'), new \DateTimeImmutable('2027-01-01')));
        $later = Event::schedule(TestWorkspace::get(), 'Salon', 'Paris', DateRange::fromDates(new \DateTimeImmutable('2027-01-02'), new \DateTimeImmutable('2027-01-02')));
        $first->addExpense('Nappe', Money::cents(5_000), TestMoment::get(), ExpenseSpread::of(null, new \DateTimeImmutable('2026-12-31')));
        $shares = ExpenseShares::among([$first, $second, $later]);

        self::assertSame([2_500, 2_500, 0], array_map(static fn (Event $event): int => $shares->totalOf($event)->amount(), [$first, $second, $later]));
    }

    public function testASharedExpenseCountsForAtLeastTwoEvents(): void
    {
        $this->expectException(TooFewSharingEvents::class);
        ExpenseSpread::of(1, null);
    }

    public function testASharedExpenseEndsAfterItsEventStarts(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());

        $this->expectException(SharingEndsBeforeEvent::class);
        $event->addExpense('Nappe', Money::cents(5_000), TestMoment::get(), ExpenseSpread::of(null, new \DateTimeImmutable('2026-07-08')));
    }

    public function testReschedulingPastAnExpenseSharingEndIsRefused(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $event->addExpense('Nappe', Money::cents(5_000), TestMoment::get(), ExpenseSpread::of(null, new \DateTimeImmutable('2026-07-20')));
        $later = DateRange::fromDates(new \DateTimeImmutable('2026-07-21'), new \DateTimeImmutable('2026-07-22'));

        try {
            $event->reschedule(new EventTerms($later));
            self::fail('The reschedule should be refused.');
        } catch (ReschedulingStrandsExpense $refused) {
            self::assertSame(['label' => 'Nappe'], $refused->parameters());
            self::assertEquals(self::period(), $event->period());
        }
    }

    public function testReschedulingKeepsExpensesStillFitting(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
        $event->addExpense('Nappe', Money::cents(5_000), TestMoment::get(), ExpenseSpread::of(null, new \DateTimeImmutable('2026-07-20')));
        $event->addExpense('Stand', Money::cents(9_000), TestMoment::get());
        $later = DateRange::fromDates(new \DateTimeImmutable('2026-07-20'), new \DateTimeImmutable('2026-07-22'));

        $event->reschedule(new EventTerms($later));

        self::assertSame($later, $event->period());
    }

    public function testRemovingUnknownExpenseFails(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());

        $this->expectException(UnknownExpense::class);
        $event->removeExpense(new Ulid());
    }

    public function testExpenseAmountMustBePositive(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());

        $this->expectException(NonPositiveAmount::class);
        $event->addExpense('Stand', Money::zero(), TestMoment::get());
    }

    public function testExpenseLabelIsRequired(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());

        $this->expectException(EmptyExpenseLabel::class);
        $event->addExpense(' ', Money::cents(100), TestMoment::get());
    }

    public function testNameIsRequired(): void
    {
        $this->expectException(EmptyEventName::class);

        Event::schedule(TestWorkspace::get(), '  ', 'Villepinte', self::period());
    }

    public function testLocationIsRequired(): void
    {
        $this->expectException(EmptyEventLocation::class);

        Event::schedule(TestWorkspace::get(), 'Japan Expo', '  ', self::period());
    }

    private static function period(): DateRange
    {
        return DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12'));
    }
}
