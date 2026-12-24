<?php

declare(strict_types=1);

namespace App\Planning\Application\TickReleaseStep;

use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\ReleaseViews;
use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class TickReleaseStepHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private ReleaseViews $views,
        private PlanningCalendar $calendar,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $releaseId, string $step, bool $done): void
    {
        $release = $this->releases->get(Ulid::fromString($releaseId));
        $release->tick($step, $done);
        $day = $this->calendar->today();
        if ($done && $day->taken->any()) {
            $dates = [];
            foreach ($this->views->of([$release], $day)[0]->steps as $scheduled) {
                $dates[$scheduled['label']] = [$scheduled['start'], $scheduled['end']];
            }
            $release->hold($release->stepsKeeping($dates));
        }
        $this->transaction->saveChanges();
    }
}
