<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanning;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventTiming;
use App\Planning\Application\PlanningDay;
use App\Planning\Application\ReleaseView;
use App\Planning\Application\RestockView;
use Symfony\Component\Uid\Ulid;

/**
 * @phpstan-import-type EventItem from PlanningView
 */
final readonly class PlanningEvents
{
    public function __construct(private EventRepository $events)
    {
    }

    /**
     * @param list<ReleaseView> $releases
     * @param list<RestockView> $restocks
     *
     * @return list<EventItem>
     */
    public function of(PlanningDay $day, array $releases, array $restocks): array
    {
        $events = [...$this->events->notOverOn($day->today), ...$this->targetedUnconfirmed($day, $releases, $restocks)];
        usort($events, static fn (Event $a, Event $b): int => [$a->period()->start(), (string) $a->id()] <=> [$b->period()->start(), (string) $b->id()]);

        return array_map(static fn (Event $event): array => [
            'id' => (string) $event->id(),
            'name' => $event->name(),
            'start' => $event->period()->start()->format('Y-m-d'),
            'end' => $event->period()->end()->format('Y-m-d'),
            'readyBy' => $day->readyByOf($event),
            'readyDaysBefore' => $day->readyDaysBeforeOf($event),
            'status' => $event->status()->value,
            'approximate' => $event->isApproximate(),
        ], $events);
    }

    /**
     * @param list<ReleaseView> $releases
     * @param list<RestockView> $restocks
     *
     * @return list<Event>
     */
    private function targetedUnconfirmed(PlanningDay $day, array $releases, array $restocks): array
    {
        $ids = array_map(static fn (RestockView $restock): string => $restock->event['id'], $restocks);
        foreach ($releases as $release) {
            if (!$release->past && null !== $release->event) {
                $ids[] = $release->event['id'];
            }
        }
        $targeted = $this->events->findByIds(array_map(Ulid::fromString(...), array_values(array_unique($ids))));

        return array_values(array_filter($targeted, static fn (Event $event): bool => !$event->isConfirmed() && EventTiming::Past !== $event->timingOn($day->today)));
    }
}
