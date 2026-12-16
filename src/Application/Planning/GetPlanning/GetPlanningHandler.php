<?php

declare(strict_types=1);

namespace App\Application\Planning\GetPlanning;

use App\Application\Planning\PlanningCalendar;
use App\Application\Planning\PlanningDay;
use App\Application\Planning\ReleaseView;
use App\Application\Planning\ReleaseViews;
use App\Application\Planning\RestockView;
use App\Application\Planning\RestockViews;
use App\Domain\Event\Event;
use App\Domain\Event\EventRepository;
use App\Domain\Planning\Agenda;
use App\Domain\Planning\AgendaEntry;
use App\Domain\Planning\AgendaRestock;
use App\Domain\Planning\AgendaStep;
use App\Domain\Planning\ReleaseRepository;
use App\Domain\Planning\RestockRepository;
use App\Domain\Shared\BusinessTime;

/**
 * @phpstan-import-type StepItem from PlanningView
 * @phpstan-import-type RestockItem from PlanningView
 * @phpstan-import-type EventItem from PlanningView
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
    ) {
    }

    public function __invoke(): PlanningView
    {
        $day = $this->calendar->today();
        $today = $day->today;
        $releases = $this->releaseViews->of($this->releases->all(), $day);
        usort($releases, static fn (ReleaseView $a, ReleaseView $b): int => $a->day <=> $b->day);
        $restocks = array_values(array_filter(
            $this->restockViews->of($this->restocks->all(), $day),
            static fn (RestockView $restock): bool => !$restock->past,
        ));
        usort($restocks, static fn (RestockView $a, RestockView $b): int => [$a->orderBy, $a->day] <=> [$b->orderBy, $b->day]);
        $agenda = Agenda::of(
            array_merge([], ...array_map(static fn (ReleaseView $release): array => $release->agenda(), $releases)),
            array_map(static fn (RestockView $restock) => $restock->agenda(), $restocks),
            $today,
        );
        $byRelease = array_column(array_map(static fn (ReleaseView $release): array => [$release->id, $release], $releases), 1, 0);
        $byRestock = array_column(array_map(static fn (RestockView $restock): array => [$restock->id, $restock], $restocks), 1, 0);

        return new PlanningView(
            BusinessTime::day($today),
            $this->upcomingEvents($day),
            self::itemsOf($agenda->late, $byRelease, $byRestock, $today),
            self::itemsOf($agenda->thisWeek, $byRelease, $byRestock, $today),
            self::itemsOf($agenda->later, $byRelease, $byRestock, $today),
            self::itemsOf($agenda->waiting, $byRelease, $byRestock, $today),
            $releases,
            $restocks,
        );
    }

    /**
     * @param list<AgendaEntry>          $entries
     * @param array<string, ReleaseView> $byRelease
     * @param array<string, RestockView> $byRestock
     *
     * @return list<StepItem|RestockItem>
     */
    private static function itemsOf(array $entries, array $byRelease, array $byRestock, \DateTimeImmutable $today): array
    {
        $items = [];
        foreach ($entries as $entry) {
            $items[] = match (true) {
                $entry instanceof AgendaStep => self::stepItem($entry, $byRelease[(string) $entry->releaseId], $today),
                $entry instanceof AgendaRestock => $byRestock[(string) $entry->restockId]->item(),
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
