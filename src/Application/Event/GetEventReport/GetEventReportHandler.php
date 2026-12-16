<?php

declare(strict_types=1);

namespace App\Application\Event\GetEventReport;

use App\Application\Event\EventResults;
use App\Application\Reporting\ProductSalesLedger;
use App\Domain\Event\EventRepository;
use App\Domain\Event\ExpenseShares;
use App\Domain\Product\ProductRepository;
use App\Domain\Reporting\ProductSales;
use Symfony\Component\Uid\Ulid;

final readonly class GetEventReportHandler
{
    public function __construct(
        private EventRepository $events,
        private ProductSalesLedger $productSales,
        private ProductRepository $products,
        private EventResults $eventResults,
    ) {
    }

    public function __invoke(string $eventId): EventReportView
    {
        $event = $this->events->get(Ulid::fromString($eventId));

        $productSales = $this->productSales->ofEvent($event->id());
        $shares = ExpenseShares::among($this->events->all());

        return EventReportView::of(
            $event,
            $this->eventResults->of($event),
            $shares,
            $productSales,
            $this->products->findByIds(ProductSales::productIds($productSales)),
        );
    }
}
