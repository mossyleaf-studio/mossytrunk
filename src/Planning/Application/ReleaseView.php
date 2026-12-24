<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Event\Domain\Event;
use App\Planning\Domain\AgendaStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseSchedule;
use App\Planning\Domain\ScheduledStep;
use App\Shared\Domain\BusinessTime;

final readonly class ReleaseView
{
    /**
     * @param array{kind: string, id: string, name: string}                                                                                                           $owner
     * @param array{id: string, name: string}|null                                                                                                                    $event
     * @param list<array{label: string, days: int|float, perDesign: bool, waiting: bool, duration: int|float, done: bool, start: string, end: string, state: string}> $steps
     * @param list<AgendaStep>                                                                                                                                        $agenda
     */
    public function __construct(
        public string $id,
        public array $owner,
        public string $day,
        public ?array $event,
        public bool $past,
        public array $steps,
        private array $agenda = [],
        private int $designs = 1,
        public bool $tight = false,
    ) {
    }

    /**
     * @return list<AgendaStep>
     */
    public function agenda(): array
    {
        return $this->agenda;
    }

    public function designs(): int
    {
        return $this->designs;
    }

    /**
     * @return array{label: string, days: int|float, perDesign: bool, waiting: bool, duration: int|float, done: bool, start: string, end: string, state: string}
     */
    public static function stepOf(ScheduledStep $step, \DateTimeImmutable $today): array
    {
        return [
            'label' => $step->label,
            'days' => $step->days,
            'perDesign' => $step->perDesign,
            'waiting' => $step->waiting,
            'duration' => $step->duration,
            'done' => $step->done,
            'start' => BusinessTime::day($step->start),
            'end' => BusinessTime::day($step->end),
            'state' => $step->stateOn($today)->value,
        ];
    }

    /**
     * @param array{kind: string, id: string, name: string} $owner
     */
    public static function of(Release $release, PlanningDay $day, int $designs, array $owner, ?Event $event): self
    {
        $today = $day->today;
        $days = null === $event ? null : $day->daysOf($event);

        $past = $release->isPastOn($today, $days);
        $scheduled = $release->scheduledSteps($days, $designs, $day->restDay, $day->taken);

        return new self(
            (string) $release->id(),
            $owner,
            BusinessTime::day($release->releaseDay($days)),
            null === $event ? null : ['id' => (string) $event->id(), 'name' => $event->name()],
            $past,
            array_map(static fn (ScheduledStep $step): array => self::stepOf($step, $today), $scheduled),
            $past ? [] : array_map(static fn (ScheduledStep $step): AgendaStep => AgendaStep::on($release->id(), $step, $today), $scheduled),
            $designs,
            !$past && null !== $event && ReleaseSchedule::noLongerFits($scheduled, $release->scheduledSteps($days, $designs, $day->restDay), $today),
        );
    }
}
