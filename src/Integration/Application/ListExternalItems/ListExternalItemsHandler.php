<?php

declare(strict_types=1);

namespace App\Integration\Application\ListExternalItems;

use App\Integration\Application\ArticleNames;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ExternalItemRepository;

final readonly class ListExternalItemsHandler
{
    public function __construct(
        private ExternalItemRepository $items,
        private ArticleNames $articleNames,
    ) {
    }

    /**
     * @return list<ExternalItemView>
     */
    public function __invoke(string $service): array
    {
        $items = $this->items->ofService($service);
        $productIds = [];
        foreach ($items as $item) {
            foreach ($item->components() as $component) {
                $productIds[] = $component->productId();
            }
        }
        $names = $this->articleNames->of($productIds);

        $views = array_map(static function (ExternalItem $item) use ($names): ExternalItemView {
            $components = [];
            foreach ($item->components() as $component) {
                $name = $names[(string) $component->productId()] ?? null;
                if (null !== $name) {
                    $components[] = ['productId' => (string) $component->productId(), 'name' => $name, 'variant' => $component->variant(), 'quantity' => $component->quantity()];
                }
            }

            return new ExternalItemView(
                (string) $item->id(),
                $item->externalRef(),
                $item->label(),
                $item->variation(),
                $components,
                $item->isOutsideCatalogue(),
                $item->seenAt()->format(\DateTimeInterface::ATOM),
            );
        }, $items);

        usort($views, static fn (ExternalItemView $a, ExternalItemView $b): int => [[] !== $a->components || $a->outsideCatalogue, $b->seenAt] <=> [[] !== $b->components || $b->outsideCatalogue, $a->seenAt]);

        return $views;
    }
}
