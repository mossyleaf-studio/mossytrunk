<?php

declare(strict_types=1);

namespace App\Integration\Application\ExportCatalogue;

use App\Integration\Application\CatalogueExporting;
use App\Integration\Application\CatalogueItem;
use App\Integration\Application\Connectors;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Translator;
use App\Shared\Domain\BusinessTime;
use Psr\Clock\ClockInterface;

final readonly class ExportCatalogueHandler
{
    public function __construct(
        private Connectors $connectors,
        private ProductRepository $products,
        private Translator $translator,
        private ClockInterface $clock,
        private SalesChannelRepository $channels,
    ) {
    }

    public function __invoke(string $service): CatalogueFile
    {
        $connector = $this->connectors->capable($service, CatalogueExporting::class);
        $channel = $this->channels->linkedTo($service);
        $items = array_map(
            static function (Product $product) use ($channel): CatalogueItem {
                $prices = [];
                foreach ($product->activeVariants() as $variant) {
                    $prices[$variant] = $product->prices()->on($channel?->id(), formatOrVariant: $variant);
                }

                return new CatalogueItem($product->displayName(), $product->category()->name(), $product->reference(), $product->prices()->on($channel?->id()), $product->activeVariants(), $prices);
            },
            array_values(array_filter($this->products->catalogue(), static fn (Product $product): bool => !$product->isArchived() && !$product->isSupply())),
        );

        return new CatalogueFile(
            $this->translator->trans('export.catalogue.filename', [
                'service' => $service,
                'date' => BusinessTime::day($this->clock->now()),
            ]),
            $connector->catalogue($items),
            \count($items),
        );
    }
}
