<?php

declare(strict_types=1);

namespace App\Integration\Application\PublishReferences;

use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\Connectors;
use App\Integration\Application\ItemReference;
use App\Integration\Application\ReferencePublishing;
use App\Integration\Domain\ExternalItemRepository;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\Sku;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class PublishReferencesHandler
{
    public function __construct(
        private Connectors $connectors,
        private ConnectionOpening $opening,
        private ExternalItemRepository $items,
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service): PublishedReferences
    {
        $connector = $this->connectors->capable($service, ReferencePublishing::class);
        $description = $connector->describe();
        $opened = $this->opening->of($connector);
        $this->transaction->commit();

        $singles = [];
        foreach ($this->items->ofService($service) as $item) {
            if ($item->isSingle()) {
                $singles[] = [$item, $item->components()[0]];
            }
        }
        $products = $this->products->findByIds(array_map(static fn (array $single): Ulid => $single[1]->productId(), $singles));

        $references = [];
        foreach ($singles as [$item, $component]) {
            $product = $products[(string) $component->productId()] ?? null;
            if ($product instanceof Product) {
                $references[] = new ItemReference($item->externalRef(), $item->variation(), Sku::of($product->reference(), $component->variant()));
            }
        }

        return new PublishedReferences($description->label, \count($references), $connector->publishReferences($opened->credentials, $references));
    }
}
