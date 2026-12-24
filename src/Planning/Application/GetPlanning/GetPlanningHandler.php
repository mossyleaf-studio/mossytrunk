<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanning;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\PlanningDay;
use App\Planning\Application\ReleaseView;
use App\Planning\Application\ReleaseViews;
use App\Planning\Application\RestockView;
use App\Planning\Application\RestockViews;
use App\Planning\Domain\Agenda;
use App\Planning\Domain\AgendaCommission;
use App\Planning\Domain\AgendaEntry;
use App\Planning\Domain\AgendaRestock;
use App\Planning\Domain\AgendaStep;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\RestockRepository;
use App\Shared\Domain\BusinessTime;

/**
 * @phpstan-import-type StepItem from PlanningView
 * @phpstan-import-type RestockItem from PlanningView
 * @phpstan-import-type EventItem from PlanningView
 * @phpstan-import-type CommissionItem from PlanningView
 */
final readonly class GetPlanningHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private RestockRepository $restocks,
        private EventRepository $events,
        private PlanningCalendar $calendar,
        private ReleaseViews $releaseViews,
        private RestockViews $restockViews,
        private CommissionItems $commissionItems,
    ) {
    }

    public function __invoke(): PlanningView
    {
        $day = $this->calendar->today();
        $today = $day->today;
        $releases = $this->releaseViews->of($this->releases->all(), $day);
        usort($releases, static fn (ReleaseView $a, ReleaseView $b): int => $a->day <=> $b->day);
        $restocks = $this->restockViews->of($this->restocks->notPastOn($today), $day);
        usort($restocks, static fn (RestockView $a, RestockView $b): int => [$a->orderBy, $a->day] <=> [$b->orderBy, $b->day]);
        $commissions = $this->commissionItems->on($day);
        $agenda = Agenda::of(
            array_merge($commissions->agenda, ...array_map(static fn (ReleaseView $release): array => $release->agenda(), $releases)),
            array_map(static fn (RestockView $restock) => $restock->agenda(), $restocks),
            $today,
        );
        $byRelease = array_column(array_map(static fn (ReleaseView $release): array => [$release->id, $release], $releases), 1, 0);
        $byRestock = array_column(array_map(static fn (RestockView $restock): array => [$restock->id, $restock], $restocks), 1, 0);

        return new PlanningView(
            BusinessTime::day($today),
            $this->upcomingEvents($day),
            self::itemsOf($agenda->late, $byRelease, $byRestock, $commissions, $today),
            self::itemsOf($agenda->thisWeek, $byRelease, $byRestock, $commissions, $today),
            self::itemsOf($agenda->later, $byRelease, $byRestock, $commissions, $today),
            self::itemsOf($agenda->waiting, $byRelease, $byRestock, $commissions, $today),
            $releases,
            $restocks,
            array_values($commissions->items),
            OverdueWork::of($releases, $commissions, $restocks, $today),
        );
    }

    /**
     * @param list<AgendaEntry>          $entries
     * @param array<string, ReleaseView> $byRelease
     * @param array<string, RestockView> $byRestock
     *
     * @return list<StepItem|RestockItem|CommissionItem>
     */
    private static function itemsOf(array $entries, array $byRelease, array $byRestock, Commissions $commissions, \DateTimeImmutable $today): array
    {
        $items = [];
        foreach ($entries as $entry) {
            $items[] = match (true) {
                $entry instanceof AgendaStep => self::stepItem($entry, $byRelease[(string) $entry->releaseId], $today),
                $entry instanceof AgendaRestock => $byRestock[(string) $entry->restockId]->item(),
                $entry instanceof AgendaCommission => $commissions->items[(string) $entry->commissionId],
                default => throw new \LogicException(),
            };
        }

        return $items;
    }

    /**
     * @return StepItem
     */
    private static function stepItem(AgendaStep $entry, ReleaseView $release, \DateTimeImmutable $today): array
    {
        return ['kind' => 'step'] + ReleaseView::stepOf($entry->step, $today) + ['release' => ['id' => $release->id, 'day' => $release->day], 'owner' => $release->owner];
    }

    /**
     * @return list<EventItem>
     */
    private function upcomingEvents(PlanningDay $day): array
    {
        return array_map(static fn (Event $event): array => [
            'id' => (string) $event->id(),
            'name' => $event->name(),
            'start' => $event->period()->start()->format('Y-m-d'),
            'end' => $event->period()->end()->format('Y-m-d'),
            'readyBy' => $day->readyByOf($event),
            'readyDaysBefore' => $day->readyDaysBeforeOf($event),
        ], $this->events->notOverOn($day->today));
    }
}
