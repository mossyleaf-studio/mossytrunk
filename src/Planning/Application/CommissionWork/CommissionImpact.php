<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork;

use App\Planning\Application\ReleaseView;
use App\Planning\Domain\CommissionSchedule;

final readonly class CommissionImpact
{
    /**
     * @param list<ReleaseChange> $changes
     * @param list<ReleaseView>   $after   the releases once changed, in the order of the changes
     */
    public function __construct(
        private array $changes,
        private array $after,
        public CommissionSchedule $schedule,
    ) {
    }

    public function apply(): void
    {
        foreach ($this->changes as $change) {
            $change->applyTo($change->release);
        }
    }

    /**
     * @return list<array{kind: string, id: string, name: string, from: string, to: string}>
     */
    public function moved(): array
    {
        $moved = [];
        foreach ($this->changes as $index => $change) {
            if (null !== $change->day) {
                $moved[] = $change->owner + ['from' => $change->release->releaseDay(null)->format('Y-m-d'), 'to' => $this->after[$index]->day];
            }
        }

        return $moved;
    }

    /**
     * @return list<array{kind: string, id: string, name: string, event: string}>
     */
    public function tight(): array
    {
        $tight = [];
        foreach ($this->after as $view) {
            if ($view->tight && null !== $view->event) {
                $tight[] = $view->owner + ['event' => $view->event['name']];
            }
        }

        return $tight;
    }
}
