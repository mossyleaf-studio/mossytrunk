<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\LinePrices;
use App\Integration\Domain\ExternalItemRepository;
use App\Integration\Domain\ServiceConnection;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Translator;
use Psr\Clock\ClockInterface;

final readonly class ExternalItemResolution
{
    public function __construct(
        private ExternalItemRepository $items,
        private ClockInterface $clock,
        private Translator $translator,
        private SalesChannelRepository $channels,
        private ExternalItemMatcher $matcher,
        private ExternalItemCreator $creator,
        private ExternalItemLinkLookup $links,
    ) {
    }

    public function resolver(ImportedCatalogue $catalogue, ServiceConnection $connection, LinePrices $linePrices, ImportTally $kept = new ImportTally()): ExternalItemResolver
    {
        return new ExternalItemResolver(
            new ExternalItemResolutionContext($catalogue, $linePrices, $this->channels->linkedTo($connection->service())?->id(), null),
            new ExternalItemMemory($this->items, $connection, $this->clock->now(), $kept),
            $this->matcher,
            $this->creator,
            $this->links,
            $connection,
            $this->translator->trans('import.unknown_product'),
        );
    }
}
