<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\PlanningDay;
use App\Planning\Application\Related;
use App\Planning\Application\ReleaseView;
use App\Planning\Application\ReleaseViews;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\ReleaseSchedule;
use App\Planning\Domain\ScheduledStep;
use App\Shared\Domain\BusinessTime;
use Symfony\Component\Uid\Ulid;

final readonly class LateReplanning
{
    public function __construct(
        private ReleaseRepository $releases,
        private ReleaseViews $views,
        private PlanningCalendar $calendar,
        private EventRepository $events,
    ) {
    }

    /**
     * @param array<string, ?string> $choices the event or plain day chosen, by release id
     *
     * @return list<Replan> the releases with steps left to do
     */
    public function of(array $choices): array
    {
        $day = $this->calendar->today();
        $ids = array_map(Ulid::fromString(...), array_keys($choices));
        $byId = $this->releases->findByIds($ids);
        $releases = array_map(static fn (Ulid $id): Release => Related::in($byId, $id, 'release'), $ids);
        $events = $this->events->findByIds(Related::ids(array_map(static fn (Release $release): ?Ulid => $release->eventId(), $releases)));
        $upcoming = [...$this->events->notOverOn($day->today), ...array_values(array_filter($this->events->unconfirmed(), static fn (Event $event): bool => !$event->status()->isCalledOff()))];
        $replans = [];
        foreach ($this->views->of($releases, $day) as $index => $view) {
            $release = $releases[$index];
            $placed = ReleaseSchedule::startingOn($day->today, $release->steps(), $view->designs(), $day->restDay, $day->taken);
            if ([] !== $placed) {
                $replans[] = $this->replan($release, $view, $placed, $day, Related::maybe($events, $release->eventId(), 'event'), $upcoming, $choices[$view->id]);
            }
        }

        return $replans;
    }

    /**
     * @param non-empty-list<ScheduledStep> $placed
     * @param list<Event>                   $upcoming
     */
    private function replan(Release $release, ReleaseView $view, array $placed, PlanningDay $day, ?Event $event, array $upcoming, ?string $choice): Replan
    {
        $end = $placed[\count($placed) - 1]->end;
        $plain = new ReplanOption(ReplanOption::PLAIN_DAY, null, null, null, false, $end->modify('+1 day'), $end);
        if (null === $event) {
            return new Replan($release, $view, $placed, $plain, []);
        }
        $current = $this->option($event, $day);
        if (!$event->status()->isCalledOff() && $this->fits($current, $end)) {
            return new Replan($release, $view, $placed, $current, []);
        }
        $options = [];
        foreach ($upcoming as $next) {
            $option = $this->option($next, $day);
            if ($this->fits($option, $end)) {
                $options[] = $option;
            }
        }
        $options[] = $plain;
        $chosen = array_find($options, static fn (ReplanOption $option): bool => $option->choice === $choice);

        return new Replan($release, $view, $placed, $chosen, $options);
    }

    private function option(Event $event, PlanningDay $day): ReplanOption
    {
        $days = $day->daysOf($event);

        return new ReplanOption((string) $event->id(), $event->id(), $event->name(), $event->status()->value, $event->isApproximate(), $days->start, $days->readyBy);
    }

    private function fits(ReplanOption $event, \DateTimeImmutable $end): bool
    {
        return BusinessTime::day($end) <= BusinessTime::day($event->lastDay);
    }
}
