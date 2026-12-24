<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanLate;

use App\Planning\Application\ReleaseView;
use App\Planning\Domain\Exception\ReleaseMomentNotChosen;
use App\Planning\Domain\Release;
use App\Planning\Domain\ScheduledStep;

final readonly class Replan
{
    /**
     * @param list<ScheduledStep> $placed
     * @param list<ReplanOption>  $options empty when the release does not have to change its event
     */
    public function __construct(
        public Release $release,
        public ReleaseView $view,
        public array $placed,
        public ?ReplanOption $target,
        public array $options,
    ) {
    }

    public function apply(): void
    {
        $target = $this->target ?? throw new ReleaseMomentNotChosen($this->view->owner['name']);
        $dates = [];
        foreach ($this->view->steps as $step) {
            $dates[$step['label']] = [$step['start'], $step['end']];
        }
        $steps = $this->release->stepsKeeping($dates);
        $this->release->schedule(null === $target->eventId ? $target->day : null, $target->eventId);
        $this->release->hold($steps);
        $this->release->place($this->placed, $target->lastDay);
    }
}
