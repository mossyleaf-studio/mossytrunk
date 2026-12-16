<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Event\Event;
use App\Domain\Planning\Release;
use App\Domain\Planning\ScheduledStep;
use App\Domain\Shared\BusinessTime;

final readonly class ReleaseView
{
    /**
     * @param array{kind: string, id: string, name: string}                                                                                                           $owner
     * @param array{id: string, name: string}|null                                                                                                                    $event
     * @param list<array{label: string, days: int|float, perDesign: bool, waiting: bool, duration: int|float, done: bool, start: string, end: string, state: string}> $steps
     */
    public function __construct(
        public string $id,
        public array $owner,
        public string $day,
        public ?array $event,
        public bool $past,
        public array $steps,
    ) {
    }

    /**
     * @param array{kind: string, id: string, name: string} $owner
     */
    public static function of(Release $release, PlanningDay $day, int $designs, array $owner, ?Event $event): self
    {
        $today = $day->today;
        $days = null === $event ? null : $day->daysOf($event);

        return new self(
            (string) $release->id(),
            $owner,
            BusinessTime::day($release->releaseDay($days)),
            null === $event ? null : ['id' => (string) $event->id(), 'name' => $event->name()],
            $release->isPastOn($today, $days),
            array_map(static fn (ScheduledStep $step): array => [
                'label' => $step->label,
                'days' => $step->days,
                'perDesign' => $step->perDesign,
                'waiting' => $step->waiting,
                'duration' => $step->duration,
                'done' => $step->done,
                'start' => BusinessTime::day($step->start),
                'end' => BusinessTime::day($step->end),
                'state' => $step->stateOn($today)->value,
            ], $release->scheduledSteps($days, $designs, $day->restDay)),
        );
    }
}
