<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Order\OrderPricing;
use App\Application\Sales\OrderChannel;
use App\Application\Stock\StockKeeper;
use App\Application\Translator;
use App\Domain\Event\EventRepository;
use App\Domain\Integration\SalesContext;

final readonly class SalesImports
{
    public function __construct(
        private OrderPricing $pricing,
        private OrderChannel $orderChannel,
        private Translator $translator,
        private EventRepository $events,
        private StockKeeper $stock,
    ) {
    }

    public function start(FetchedSales $fetched, ExternalItemResolver $resolver): SalesImport
    {
        $service = $fetched->description->key;
        $atEvent = SalesContext::AtEvent === $fetched->connection->salesContext();
        $rules = $atEvent ? $this->pricing->rules() : null;
        $linked = $this->orderChannel->of($service, null);
        $needsEvent = $atEvent || (null !== $linked && !$linked->acceptsOrderWithoutEvent());

        return new SalesImport($service, $fetched->connection, $resolver, $needsEvent, $rules, $this->translator->trans('import.discount', ['service' => $fetched->description->label]), $this->events, $this->orderChannel, $this->stock);
    }
}
