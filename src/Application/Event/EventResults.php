<?php

declare(strict_types=1);

namespace App\Application\Event;

use App\Application\Reporting\SalesLedger;
use App\Application\Stock\ConsumedSupplies;
use App\Domain\Event\Event;
use App\Domain\Event\EventRepository;
use App\Domain\Event\ExpenseShares;
use App\Domain\Reporting\SalesFigures;
use App\Domain\Reporting\SalesTotals;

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
