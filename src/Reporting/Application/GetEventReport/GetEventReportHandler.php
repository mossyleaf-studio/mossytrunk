<?php

declare(strict_types=1);

namespace App\Reporting\Application\GetEventReport;

use App\Event\Domain\ConfirmedEvents;
use App\Event\Domain\EventRepository;
use App\Event\Domain\ExpenseShares;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\EventResults;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Domain\ProductSales;
use Symfony\Component\Uid\Ulid;

final readonly class GetEventReportHandler
{
    public function __construct(
        private EventRepository $events,
        private ConfirmedEvents $confirmedEvents,
        private ProductSalesLedger $productSales,
        private ProductRepository $products,
        private EventResults $eventResults,
    ) {
    }

    public function __invoke(string $eventId): EventReportView
    {
        $event = $this->confirmedEvents->get(Ulid::fromString($eventId));

        $productSales = $this->productSales->ofEvent($event->id());
        $events = $this->events->all();
        $shares = ExpenseShares::among($events);

        return EventReportView::of(
            $event,
            $this->eventResults->of($event, $events),
            $shares,
            $this->eventResults->rates($event),
            $productSales,
            $this->products->findByIds(ProductSales::productIds($productSales)),
        );
    }
}
