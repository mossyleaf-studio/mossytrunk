<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use App\Event\Domain\Event;
use App\Event\Domain\ExpenseShares;
use App\Reporting\Domain\SalesFigures;
use App\Reporting\Domain\SalesTotals;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\ContributionRates;
use App\Stock\Application\ConsumedSupplies;

final readonly class EventResults
{
    public function __construct(
        private SalesLedger $sales,
        private ConsumedSupplies $consumedSupplies,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @param list<Event> $events
     *
     * @return array<string, SalesFigures>
     */
    public function byEvent(array $events): array
    {
        $shares = ExpenseShares::among($events);
        $sales = $this->sales->totalsByEvent();
        $consumed = $this->consumedSupplies->byEvent();

        $results = [];
        foreach ($events as $event) {
            $key = (string) $event->id();
            $results[$key] = SalesFigures::of($sales[$key] ?? SalesTotals::zero(), $shares->totalOf($event), $this->rates($event), $consumed[$key] ?? null, $event->donationsTotal());
        }

        return $results;
    }

    /**
     * @param list<Event> $events
     */
    public function of(Event $event, array $events): SalesFigures
    {
        return SalesFigures::of(
            $this->sales->totalsOfEvent($event->id()),
            ExpenseShares::among($events)->totalOf($event),
            $this->rates($event),
            $this->consumedSupplies->atEvent($event->id()),
            $event->donationsTotal(),
        );
    }

    public function rates(Event $event): ContributionRates
    {
        return $this->workspace->current()->contributionRates()->of((int) $event->period()->start()->format('Y'));
    }
}
