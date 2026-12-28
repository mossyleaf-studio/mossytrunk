<?php

declare(strict_types=1);

namespace App\Tests\Unit\Event\Domain;

use App\Event\Domain\Event;
use App\Event\Domain\EventActivity;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventScheduler;
use App\Event\Domain\EventTerms;
use App\Event\Domain\Exception\OrdersOutsidePeriod;
use App\Event\Domain\Exception\OverlappingEvent;
use App\Event\Domain\SalesOutside;
use App\Shared\Domain\DateRange;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class EventSchedulerTest extends TestCase
{
    public function testAFreePeriodSchedulesTheEvent(): void
    {
        $events = $this->createStub(EventRepository::class);
        $events->method('findOverlapping')->willReturn(null);

        $event = (new EventScheduler($events, self::salesOutside(0), $this->createStub(EventActivity::class)))->schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', new EventTerms(self::period()));

        self::assertSame('Japan Expo', $event->name());
    }

    public function testAnOccupiedPeriodRefusesTheEvent(): void
    {
        $this->expectExceptionObject(new OverlappingEvent('Japan Expo'));

        (new EventScheduler($this->repositoryHolding(self::existing()), self::salesOutside(0), $this->createStub(EventActivity::class)))->schedule(TestWorkspace::get(), 'Autre', 'Lille', new EventTerms(self::period()));
    }

    public function testAnOccupiedPeriodRefusesTheMove(): void
    {
        $event = Event::schedule(TestWorkspace::get(), 'Autre', 'Lille', DateRange::fromDates(new \DateTimeImmutable('2026-08-01'), new \DateTimeImmutable('2026-08-02')));

        try {
            (new EventScheduler($this->repositoryHolding(self::existing()), self::salesOutside(0), $this->createStub(EventActivity::class)))->reschedule($event, new EventTerms(self::period()));
            self::fail('The move should be refused');
        } catch (OverlappingEvent) {
            self::assertSame('2026-08-01', $event->period()->start()->format('Y-m-d'));
        }
    }

    public function testAFreePeriodMovesTheEvent(): void
    {
        $events = $this->createStub(EventRepository::class);
        $events->method('findOverlapping')->willReturn(null);
        $event = self::existing();

        (new EventScheduler($events, self::salesOutside(0), $this->createStub(EventActivity::class)))->reschedule($event, new EventTerms(DateRange::fromDates(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2026-09-02'))));

        self::assertSame('2026-09-01', $event->period()->start()->format('Y-m-d'));
    }

    public function testOrdersLeftOutsideRefuseTheMove(): void
    {
        $events = $this->createStub(EventRepository::class);
        $events->method('findOverlapping')->willReturn(null);
        $event = self::existing();

        try {
            (new EventScheduler($events, self::salesOutside(3), $this->createStub(EventActivity::class)))->reschedule($event, new EventTerms(DateRange::fromDates(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2026-09-02'))));
            self::fail('The move should be refused');
        } catch (OrdersOutsidePeriod $refused) {
            self::assertEquals(new OrdersOutsidePeriod(3), $refused);
            self::assertSame('2026-07-09', $event->period()->start()->format('Y-m-d'));
        }
    }

    private static function salesOutside(int $count): SalesOutside
    {
        $salesOutside = self::createStub(SalesOutside::class);
        $salesOutside->method('count')->willReturn($count);

        return $salesOutside;
    }

    private function repositoryHolding(Event $event): EventRepository
    {
        $events = $this->createStub(EventRepository::class);
        $events->method('findOverlapping')->willReturn($event);

        return $events;
    }

    private static function existing(): Event
    {
        return Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::period());
    }

    private static function period(): DateRange
    {
        return DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12'));
    }
}
