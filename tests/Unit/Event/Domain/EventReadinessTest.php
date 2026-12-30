<?php

declare(strict_types=1);

namespace App\Tests\Unit\Event\Domain;

use App\Event\Domain\Event;
use App\Event\Domain\EventTerms;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Exception\NegativeReadyMargin;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class EventReadinessTest extends TestCase
{
    public function testAnEventIsReadyTheWorkspaceMarginBeforeItsFirstDay(): void
    {
        $event = self::event('2026-12-13 10:00', '2026-12-14 18:00');

        self::assertNull($event->readyDaysBefore());
        self::assertSame('2026-12-10 00:00 Europe/Paris', $event->readyBy(3)->format('Y-m-d H:i e'));
    }

    public function testAnEventLoadedInAnEasternZoneIsReadyOnTheSameDay(): void
    {
        $event = self::event('2026-12-13', '2026-12-14');
        $stored = new \ReflectionProperty(Event::class, 'period');
        $tokyo = new \DateTimeZone('Asia/Tokyo');
        $loaded = new \ReflectionClass(DateRange::class);
        $range = $loaded->newInstanceWithoutConstructor();
        $loaded->getProperty('start')->setValue($range, new \DateTimeImmutable('2026-12-13', $tokyo));
        $loaded->getProperty('end')->setValue($range, new \DateTimeImmutable('2026-12-14', $tokyo));
        $stored->setValue($event, $range);

        self::assertSame('2026-12-10', BusinessTime::day($event->readyBy(3)));
    }

    public function testAnEventLoadedInAnEasternZoneStartsInTheYearOfItsFirstDay(): void
    {
        $event = self::event('2027-01-01', '2027-01-02');
        $tokyo = new \DateTimeZone('Asia/Tokyo');
        $loaded = new \ReflectionClass(DateRange::class);
        $range = $loaded->newInstanceWithoutConstructor();
        $loaded->getProperty('start')->setValue($range, new \DateTimeImmutable('2027-01-01', $tokyo));
        $loaded->getProperty('end')->setValue($range, new \DateTimeImmutable('2027-01-02', $tokyo));
        new \ReflectionProperty(Event::class, 'period')->setValue($event, $range);

        self::assertTrue($event->period()->startsIn(2027));
        self::assertFalse($event->period()->startsIn(2026));
    }

    public function testItsOwnMarginWinsOverTheWorkspaceOne(): void
    {
        $event = self::event('2026-12-13', '2026-12-14');

        $event->planReadiness(5);

        self::assertSame(5, $event->readyDaysBefore());
        self::assertSame('2026-12-08', BusinessTime::day($event->readyBy(3)));
    }

    public function testAMarginOfZeroMeansReadyOnTheFirstDay(): void
    {
        $event = self::event('2026-12-13', '2026-12-14');

        $event->planReadiness(0);

        self::assertSame('2026-12-13', BusinessTime::day($event->readyBy(3)));
        self::assertSame('2026-12-13', BusinessTime::day(self::event('2026-12-13', '2026-12-14')->readyBy(0)));
    }

    public function testClearingItsMarginFallsBackToTheWorkspaceOne(): void
    {
        $event = self::event('2026-12-13', '2026-12-14');
        $event->planReadiness(5);

        $event->planReadiness(null);

        self::assertNull($event->readyDaysBefore());
        self::assertSame('2026-12-10', BusinessTime::day($event->readyBy(3)));
    }

    public function testTheReadyByDayStaysAParisMidnightAcrossTheSpringClockChange(): void
    {
        self::assertSame('2026-03-27 00:00 Europe/Paris', self::event('2026-03-30', '2026-03-31')->readyBy(3)->format('Y-m-d H:i e'));
    }

    public function testTheReadyByDayFollowsAReschedule(): void
    {
        $event = self::event('2026-12-13', '2026-12-14');

        $event->reschedule(new EventTerms(DateRange::fromDates(BusinessTime::at('2027-01-10'), BusinessTime::at('2027-01-11'))));

        self::assertSame('2027-01-07', BusinessTime::day($event->readyBy(3)));
    }

    public function testANegativeMarginIsRefused(): void
    {
        $this->expectException(NegativeReadyMargin::class);

        self::event('2026-12-13', '2026-12-14')->planReadiness(-1);
    }

    private static function event(string $start, string $end): Event
    {
        return Event::schedule(TestWorkspace::get(), 'Marché de Noël', 'Lyon', DateRange::fromDates(BusinessTime::at($start), BusinessTime::at($end)));
    }
}
