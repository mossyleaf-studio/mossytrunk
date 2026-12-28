<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Application\UpdateEvent\UpdateEvent;
use App\Event\Application\UpdateEvent\UpdateEventHandler;
use App\Event\Domain\EventStatus;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\GetPlanning\PlanningView;
use App\Planning\Application\ReplanLate\Apply\ReplanLateHandler;
use App\Planning\Application\ReplanLate\Preview\PreviewReplanLateHandler;
use App\Planning\Domain\Exception\ReleaseMomentNotChosen;
use App\Planning\Domain\PlannedStep;
use App\Tests\Support\SyncsMossyDew;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class UnconfirmedEventTargetsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use SyncsMossyDew;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        self::withoutRestDay();
    }

    public function testAReleaseFollowsAnEventFromToApplyToConfirmedThenDropped(): void
    {
        $eventId = $this->event('Salon', '2026-12-05', EventStatus::ToApply);
        self::releaseOfCollection('Forêt', null, $eventId, [new PlannedStep('Croquis', 2)]);
        self::linkMossyDew(self::actAsMemberOf(), 'mdp_alice');

        $planning = $this->planning();
        $release = $planning->releases[0];
        self::assertSame(['2026-12-05', 'to_apply', '2026-12-01', '2026-12-02'], [$release->day, $release->event['status'] ?? null, $release->steps[0]['start'], $release->steps[0]['end']]);
        self::assertSame([['Salon', 'to_apply']], array_map(static fn (array $event): array => [$event['name'], $event['status']], $planning->events));
        self::sync();
        $task = self::remoteTasks('mdp_alice')['Croquis · Collection Forêt'];

        $this->reschedule($eventId, '2026-12-12', EventStatus::Confirmed);
        self::sync();
        $moved = self::remoteTasks('mdp_alice');
        self::assertSame(['Croquis · Collection Forêt'], array_keys($moved));
        self::assertSame([$task->id, '2026-12-08'], [$moved['Croquis · Collection Forêt']->id, $moved['Croquis · Collection Forêt']->content->plannedOn]);
        self::assertSame('confirmed', $this->planning()->releases[0]->event['status'] ?? null);

        $this->reschedule($eventId, '2026-12-12', EventStatus::Dropped);
        self::sync();
        self::assertSame(['Croquis · Collection Forêt'], array_keys(self::remoteTasks('mdp_alice')));
        $planning = $this->planning();
        self::assertSame(['dropped', '2026-12-08'], [$planning->releases[0]->event['status'] ?? null, $planning->releases[0]->steps[0]['start']]);
        self::assertSame(['dropped'], array_column($planning->events, 'status'));
    }

    public function testAnUnconfirmedEventWithNothingLinkedStaysOutOfThePlanning(): void
    {
        $this->event('Salon', '2026-12-05', EventStatus::Applied);

        self::assertSame([], $this->planning()->events);
    }

    public function testLateWorkOfARefusedEventIsAlertedAndPlannedAgainOnlyWhereChosen(): void
    {
        $refused = $this->event('Refusé', '2026-11-28', EventStatus::Applied);
        $releaseId = self::releaseOfCollection('Forêt', null, $refused, [new PlannedStep('Croquis', 2)]);
        $this->reschedule($refused, '2026-11-28', EventStatus::Refused);
        $maybe = $this->event('Peut-être', '2026-12-10', EventStatus::ToApply);
        $sure = $this->event('Sûr', '2026-12-20', EventStatus::Confirmed);
        $this->event('Abandonné', '2026-12-15', EventStatus::Dropped);

        self::mockTime('2026-11-30 10:00');
        self::assertSame([[$releaseId, 'refused']], array_map(static fn (array $item): array => [$item['id'], $item['eventStatus']], $this->planning()->overdue));
        $preview = self::getContainer()->get(PreviewReplanLateHandler::class)([$releaseId => null])->releases[0];
        self::assertSame(['refused', null], [$preview['fromStatus'], $preview['to']]);
        self::assertSame([$sure, $maybe, 'day'], array_column($preview['options'], 'choice'));
        self::assertSame([false, false, false], array_column($preview['options'], 'approximate'));

        $this->expectException(ReleaseMomentNotChosen::class);
        self::getContainer()->get(ReplanLateHandler::class)([$releaseId => null]);
    }

    public function testAReleaseOfAnUnconfirmedEventStaysOnItWhenItStillFits(): void
    {
        $eventId = $this->event('Salon', '2026-11-28', EventStatus::Applied);
        $releaseId = self::releaseOfCollection('Forêt', null, $eventId, [new PlannedStep('Croquis', 2)]);

        self::mockTime('2026-11-24 10:00');
        $preview = self::getContainer()->get(PreviewReplanLateHandler::class)([$releaseId => null])->releases[0];

        self::assertSame(['Salon', 'applied', []], [$preview['toEvent'], $preview['toStatus'], $preview['options']]);
    }

    public function testThePlanningListsEachTargetedEventOnceSoonestFirst(): void
    {
        self::releaseOfCollection('Forêt', null, $this->event('Sûr', '2026-12-20', EventStatus::Confirmed), [new PlannedStep('Croquis', 2)]);
        self::releaseOfCollection('Rivière', null, $this->event('Peut-être', '2026-12-05', EventStatus::ToApply), [new PlannedStep('Croquis', 2)]);

        self::assertSame(['Peut-être', 'Sûr'], array_column($this->planning()->events, 'name'));
    }

    public function testAPreviewTellsWhichDatesAreEstimates(): void
    {
        $month = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-01-31'), status: EventStatus::ToApply, approximate: true));
        $estimated = self::releaseOfCollection('Forêt', null, $month, [new PlannedStep('Croquis', 2)]);
        $plain = self::releaseOfCollection('Rivière', '2026-11-12', null, [new PlannedStep('Croquis', 2)]);

        self::mockTime('2026-11-20 10:00');
        $preview = self::getContainer()->get(PreviewReplanLateHandler::class)([$estimated => null, $plain => null])->releases;

        self::assertSame([[true, true], [false, false]], array_map(static fn (array $item): array => [$item['fromApproximate'], $item['toApproximate']], $preview));
    }

    private function planning(): PlanningView
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(GetPlanningHandler::class)();
    }

    private function event(string $name, string $day, EventStatus $status): string
    {
        return (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent($name, 'Lyon', new \DateTimeImmutable($day), new \DateTimeImmutable($day), status: $status));
    }

    private function reschedule(string $eventId, string $day, EventStatus $status): void
    {
        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($eventId, 'Salon', 'Lyon', new \DateTimeImmutable($day), new \DateTimeImmutable($day), status: $status));
        self::getContainer()->get(EntityManagerInterface::class)->clear();
    }
}
