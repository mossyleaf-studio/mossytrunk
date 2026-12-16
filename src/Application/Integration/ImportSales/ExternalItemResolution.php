<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\LinePrices;
use App\Application\Translator;
use App\Domain\Integration\ExternalItemRepository;
use App\Domain\Integration\ServiceConnection;
use App\Domain\Sales\SalesChannelRepository;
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

    public function resolver(ImportedCatalogue $catalogue, ServiceConnection $connection, LinePrices $linePrices): ExternalItemResolver
    {
        return new ExternalItemResolver(
            new ExternalItemResolutionContext($catalogue, $linePrices, $this->channels->linkedTo($connection->service())?->id(), null),
            new ExternalItemMemory($this->items, $connection, $this->clock->now()),
            $this->matcher,
            $this->creator,
            $this->links,
            $connection,
            $this->translator->trans('import.unknown_product'),
        );
    }
}
