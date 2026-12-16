<?php

declare(strict_types=1);

namespace App\Event\Application;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Event\Domain\ExpenseShares;
use App\Reporting\Application\SalesLedger;
use App\Reporting\Domain\SalesFigures;
use App\Reporting\Domain\SalesTotals;
use App\Stock\Application\ConsumedSupplies;

final readonly class EventResults
{
    public function __construct(
        private EventRepository $events,
        private SalesLedger $sales,
        private ConsumedSupplies $consumedSupplies,
    ) {
    }

    /**
     * @return array<string, SalesFigures>
     */
    public function byEvent(): array
    {
        $events = $this->events->all();
        $shares = ExpenseShares::among($events);
        $sales = $this->sales->totalsByEvent();
        $consumed = $this->consumedSupplies->byEvent();

        $results = [];
        foreach ($events as $event) {
            $key = (string) $event->id();
            $results[$key] = SalesFigures::of($sales[$key] ?? SalesTotals::zero(), $shares->totalOf($event), $consumed[$key] ?? null, $event->donationsTotal());
        }

        return $results;
    }

    public function of(Event $event): SalesFigures
    {
        return SalesFigures::of(
            $this->sales->totalsOfEvent($event->id()),
            ExpenseShares::among($this->events->all())->totalOf($event),
            $this->consumedSupplies->atEvent($event->id()),
            $event->donationsTotal(),
        );
    }
}
