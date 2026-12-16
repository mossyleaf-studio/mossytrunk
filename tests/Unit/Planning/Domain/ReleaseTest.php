<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Event\Domain\Event;
use App\Planning\Domain\EventDays;
use App\Planning\Domain\Exception\DayAndEvent;
use App\Planning\Domain\Exception\DayOrEventMissing;
use App\Planning\Domain\Exception\DuplicateStepLabel;
use App\Planning\Domain\Exception\EmptyStepLabel;
use App\Planning\Domain\Exception\NonPositiveStepDuration;
use App\Planning\Domain\Exception\UnknownStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ScheduledStep;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ReleaseTest extends TestCase
{
    private const array STEPS = [
        ['label' => 'Dessin', 'days' => 3],
        ['label' => 'Impression', 'days' => 2],
    ];

    public function testACollectionReleasesOnADay(): void
    {
        $collectionId = new Ulid();

        $release = Release::ofCollection(TestWorkspace::get(), $collectionId, BusinessTime::at('2026-07-09 14:00'), null, self::STEPS);

        self::assertSame($collectionId, $release->collectionId());
        self::assertNull($release->designId());
        self::assertNull($release->eventId());
        self::assertSame(TestWorkspace::get(), $release->workspace());
        self::assertSame('2026-07-09', $release->day()?->format('Y-m-d'));
        self::assertSame('2026-07-09 00:00', $release->releaseDay(null)->format('Y-m-d H:i'));
        self::assertSame([
            ['label' => 'Dessin', 'days' => 3, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Impression', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], $release->steps());
    }

    public function testADesignReleasesAtAnEventAndFollowsItsReschedule(): void
    {
        $designId = new Ulid();
        $event = self::event('2026-07-09', '2026-07-12');

        $release = Release::ofDesign(TestWorkspace::get(), $designId, null, $event->id(), self::STEPS);

        self::assertSame($designId, $release->designId());
        self::assertNull($release->collectionId());
        self::assertSame($event->id(), $release->eventId());
        self::assertNull($release->day());
        self::assertSame('2026-07-09', $release->releaseDay(self::daysOf($event))->format('Y-m-d'));

        $event->reschedule(DateRange::fromDates(BusinessTime::at('2026-08-01'), BusinessTime::at('2026-08-02')));

        self::assertSame('2026-08-01', $release->releaseDay(self::daysOf($event))->format('Y-m-d'));
        self::assertSame(['2026-07-25', '2026-07-28'], array_map(static fn (ScheduledStep $step): string => $step->start->format('Y-m-d'), $release->scheduledSteps(self::daysOf($event), 1, null)));
    }

    public function testOnAnEventTheLastStepEndsOnItsReadyByDay(): void
    {
        $event = self::event('2026-12-13', '2026-12-14');
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), null, $event->id(), self::STEPS);

        self::assertSame([['2026-12-06', '2026-12-08'], ['2026-12-09', '2026-12-10']], self::datesOf($release->scheduledSteps(self::daysOf($event), 1, null)));

        $event->planReadiness(0);

        self::assertSame([['2026-12-09', '2026-12-11'], ['2026-12-12', '2026-12-13']], self::datesOf($release->scheduledSteps(self::daysOf($event), 1, null)));
    }

    public function testOnADayTheLastStepEndsTheDayBeforeWhateverTheMargin(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-12-13'), null, self::STEPS);

        self::assertSame([['2026-12-08', '2026-12-10'], ['2026-12-11', '2026-12-12']], self::datesOf($release->scheduledSteps(null, 1, null)));
    }

    public function testADesignReleasesOnADay(): void
    {
        $designId = new Ulid();

        $release = Release::ofDesign(TestWorkspace::get(), $designId, BusinessTime::at('2026-07-09 14:00'), null, self::STEPS);

        self::assertSame($designId, $release->designId());
        self::assertNull($release->collectionId());
        self::assertNull($release->eventId());
        self::assertSame('2026-07-09 00:00', $release->releaseDay(null)->format('Y-m-d H:i'));
    }

    public function testAReleaseOnAnEventCannotTellItsDayWithoutTheEventDays(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), null, new Ulid(), self::STEPS);

        $this->expectException(DayOrEventMissing::class);

        $release->releaseDay(null);
    }

    public function testAReleaseNeedsADayOrAnEvent(): void
    {
        $this->expectException(DayOrEventMissing::class);

        Release::ofCollection(TestWorkspace::get(), new Ulid(), null, null, self::STEPS);
    }

    public function testAReleaseCannotHaveBothADayAndAnEvent(): void
    {
        $this->expectException(DayAndEvent::class);

        Release::ofDesign(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), new Ulid(), self::STEPS);
    }

    public function testRescheduleMovesFromADayToAnEvent(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, self::STEPS);
        $event = self::event('2026-09-05', '2026-09-06');

        $release->schedule(null, $event->id());

        self::assertNull($release->day());
        self::assertSame($event->id(), $release->eventId());
        self::assertSame('2026-09-05', $release->releaseDay(self::daysOf($event))->format('Y-m-d'));
    }

    public function testRescheduleStillNeedsADayOrAnEvent(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, self::STEPS);

        $this->expectException(DayOrEventMissing::class);

        $release->schedule(null, null);
    }

    public function testStepLabelsAreTrimmed(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [['label' => '  Dessin ', 'days' => 1]]);

        self::assertSame([['label' => 'Dessin', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false]], $release->steps());
    }

    public function testAStepNeedsALabel(): void
    {
        $this->expectException(EmptyStepLabel::class);

        Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [['label' => '  ', 'days' => 1]]);
    }

    public function testStepLabelsAreUnique(): void
    {
        $this->expectExceptionObject(new DuplicateStepLabel('Dessin'));

        Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [['label' => 'Dessin', 'days' => 1], ['label' => ' Dessin', 'days' => 2]]);
    }

    public function testAStepLastsAtLeastOneDay(): void
    {
        $this->expectExceptionObject(new NonPositiveStepDuration('Dessin'));

        Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [['label' => 'Dessin', 'days' => 0]]);
    }

    public function testTickingAStepMarksItDoneThenUndone(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, self::STEPS);

        $release->tick('Impression', true);

        self::assertSame([false, true], array_column($release->steps(), 'done'));

        $release->tick('Impression', false);

        self::assertSame([false, false], array_column($release->steps(), 'done'));
    }

    public function testTickingAnUnknownStepFails(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, self::STEPS);

        $this->expectExceptionObject(new UnknownStep('Vernissage'));

        $release->tick('Vernissage', true);
    }

    public function testReplanKeepsTheGivenDoneFlags(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, self::STEPS);
        $release->tick('Dessin', true);

        $release->replan([
            ['label' => 'Impression', 'days' => 4, 'perDesign' => false, 'waiting' => false, 'done' => true],
            ['label' => 'Dessin', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Emballage', 'days' => 1],
        ]);

        self::assertSame([
            ['label' => 'Impression', 'days' => 4, 'perDesign' => false, 'waiting' => false, 'done' => true],
            ['label' => 'Dessin', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Emballage', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], $release->steps());
    }

    public function testAPerDesignStepLastsItsDaysTimesTheCollectionDesigns(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-12-13'), null, [
            ['label' => 'Croquis', 'days' => 0.5, 'perDesign' => true, 'waiting' => false],
            ['label' => 'Impression', 'days' => 2],
        ]);

        self::assertSame([['2026-12-09', '2026-12-10'], ['2026-12-11', '2026-12-12']], self::datesOf($release->scheduledSteps(null, 4, null)));
    }

    public function testAReleaseIsPastOnceItsDayIsBehindToday(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, self::STEPS);

        self::assertFalse($release->isPastOn(BusinessTime::at('2026-07-08 23:00'), null));
        self::assertFalse($release->isPastOn(BusinessTime::at('2026-07-09 22:00'), null));
        self::assertTrue($release->isPastOn(BusinessTime::at('2026-07-10 00:30'), null));
    }

    /**
     * @param list<ScheduledStep> $steps
     *
     * @return list<array{string, string}>
     */
    private static function datesOf(array $steps): array
    {
        return array_map(static fn (ScheduledStep $step): array => [BusinessTime::day($step->start), BusinessTime::day($step->end)], $steps);
    }

    private static function daysOf(Event $event): EventDays
    {
        return new EventDays($event->period()->start(), $event->readyBy(3));
    }

    private static function event(string $start, string $end): Event
    {
        return Event::schedule(TestWorkspace::get(), 'Japan Expo', 'Villepinte', DateRange::fromDates(BusinessTime::at($start), BusinessTime::at($end)));
    }
}
