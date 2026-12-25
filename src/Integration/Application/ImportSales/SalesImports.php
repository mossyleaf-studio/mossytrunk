<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Event\Domain\EventRepository;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\ServiceConnection;
use App\Order\Application\OrderPricing;
use App\Sales\Application\OrderChannel;
use App\Shared\Application\Translator;
use App\Stock\Application\SaleStock;

final readonly class SalesImports
{
    public function __construct(
        private OrderPricing $pricing,
        private OrderChannel $orderChannel,
        private Translator $translator,
        private EventRepository $events,
        private SaleStock $stock,
    ) {
    }

    public function start(FetchedSales $fetched, ServiceConnection $connection, ExternalItemResolver $resolver): SalesImport
    {
        $service = $fetched->description->key;
        $atEvent = SalesContext::AtEvent === $connection->salesContext();
        $rules = $atEvent ? $this->pricing->rules() : null;
        $linked = $this->orderChannel->of($service, null);
        $needsEvent = $atEvent || (null !== $linked && !$linked->acceptsOrderWithoutEvent());

        return new SalesImport($service, $connection, $resolver, $needsEvent, $rules, $this->translator->trans('import.discount', ['service' => $fetched->description->label]), $this->events, $this->orderChannel, $this->stock);
    }
}
