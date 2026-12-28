<?php

declare(strict_types=1);

namespace App\Tests\Unit\Event\Domain;

use App\Event\Domain\ApplicationClosing;
use App\Event\Domain\ConfirmedEvents;
use App\Event\Domain\Event;
use App\Event\Domain\EventActivity;
use App\Event\Domain\EventApplication;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventScheduler;
use App\Event\Domain\EventStatus;
use App\Event\Domain\EventTerms;
use App\Event\Domain\Exception\ApplicationClosesAfterEvent;
use App\Event\Domain\Exception\ApplicationClosesBeforeOpening;
use App\Event\Domain\Exception\ApplicationOpensAfterEvent;
use App\Event\Domain\Exception\ConfirmingApproximateDates;
use App\Event\Domain\Exception\EventNotConfirmed;
use App\Event\Domain\Exception\InvalidApplicationLink;
use App\Event\Domain\Exception\MissingClosingDay;
use App\Event\Domain\Exception\NotAWholeMonth;
use App\Event\Domain\Exception\UnconfirmingEventWithActivity;
use App\Event\Domain\SalesOutside;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventTermsTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<\Throwable>, \Closure(): mixed}>
     */
    public static function refusals(): iterable
    {
        $july = self::range('2027-07-01', '2027-07-31');
        $day = static fn (string $date): \DateTimeImmutable => BusinessTime::at($date);

        yield 'confirmed month' => [ConfirmingApproximateDates::class, static fn () => new EventTerms($july, EventStatus::Confirmed, true)];
        yield 'part of a month' => [NotAWholeMonth::class, static fn () => new EventTerms(self::range('2027-07-02', '2027-07-31'), EventStatus::Applied, true)];
        yield 'month not ending' => [NotAWholeMonth::class, static fn () => new EventTerms(self::range('2027-07-01', '2027-07-30'), EventStatus::Applied, true)];
        yield 'no closing day' => [MissingClosingDay::class, static fn () => EventApplication::of(closing: ApplicationClosing::Day)];
        yield 'closing before opening' => [ApplicationClosesBeforeOpening::class, static fn () => EventApplication::of($day('2027-02-02'), ApplicationClosing::Day, $day('2027-02-01'))];
        yield 'closing after the event' => [ApplicationClosesAfterEvent::class, static fn () => new EventTerms($july, application: EventApplication::of(closing: ApplicationClosing::Day, closesOn: $day('2027-08-01')))];
        yield 'opening after the event' => [ApplicationOpensAfterEvent::class, static fn () => new EventTerms($july, application: EventApplication::of($day('2027-08-01')))];
        yield 'script link' => [InvalidApplicationLink::class, static fn () => EventApplication::of(link: 'javascript:alert(1)')];
        yield 'link with a space' => [InvalidApplicationLink::class, static fn () => EventApplication::of(link: 'https://example.org/a b')];
        yield 'link without host' => [InvalidApplicationLink::class, static fn () => EventApplication::of(link: 'https://')];
    }

    /**
     * @param class-string<\Throwable> $refusal
     * @param \Closure(): mixed        $act
     */
    #[DataProvider('refusals')]
    public function testRefuses(string $refusal, \Closure $act): void
    {
        $this->expectException($refusal);

        $act();
    }

    public function testKeepsAClosingDayOnlyForTheClosingDay(): void
    {
        $application = EventApplication::of(closing: ApplicationClosing::UntilEvent, closesOn: BusinessTime::at('2027-01-01'), link: '  ');

        self::assertSame([null, null], [$application->closesOn(), $application->link()]);
    }

    public function testAcceptsALinkWhateverTheCaseOfItsScheme(): void
    {
        self::assertSame('HTTPS://Example.org', EventApplication::of(link: 'HTTPS://Example.org')->link());
    }

    public function testAnUnconfirmedEventIsNotFoundAsConfirmed(): void
    {
        $event = self::event();
        $event->reschedule(new EventTerms($event->period(), EventStatus::Refused));
        $events = $this->createStub(EventRepository::class);
        $events->method('get')->willReturn($event);
        $this->expectException(EventNotConfirmed::class);

        new ConfirmedEvents($events)->get($event->id());
    }

    public function testAnEventWithActivityStaysConfirmed(): void
    {
        $event = self::event();
        $activity = $this->createStub(EventActivity::class);
        $activity->method('exists')->willReturn(true);
        $this->expectException(UnconfirmingEventWithActivity::class);

        new EventScheduler($this->createStub(EventRepository::class), $this->createStub(SalesOutside::class), $activity)
            ->reschedule($event, new EventTerms($event->period(), EventStatus::Dropped));
    }

    private static function event(): Event
    {
        return Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', self::range('2027-07-09', '2027-07-12'));
    }

    private static function range(string $start, string $end): DateRange
    {
        return DateRange::fromDates(BusinessTime::at($start), BusinessTime::at($end));
    }
}
