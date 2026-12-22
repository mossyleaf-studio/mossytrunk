<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

final readonly class ImportReport
{
    /**
     * @param list<string> $datesWithoutEvent
     * @param list<string> $unreadableReferences
     */
    public function __construct(
        public string $service,
        public string $label,
        public int $ordersImported,
        public int $ordersAlreadyImported,
        public int $productsCreated,
        public int $typesCreated,
        public int $ordersWithoutEvent,
        public array $datesWithoutEvent,
        public int $ordersWaitingForItems,
        public int $itemsToLink,
        public int $salesWithoutItems,
        public int $linksDropped,
        public int $feesUpdated = 0,
        public int $ordersCancelled = 0,
        public int $salesUnreadable = 0,
        public array $unreadableReferences = [],
    ) {
    }

    public function ordersLeftOut(): int
    {
        return $this->ordersWaitingForItems + $this->ordersWithoutEvent + $this->salesUnreadable;
    }
}
