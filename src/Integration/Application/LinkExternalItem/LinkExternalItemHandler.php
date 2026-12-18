<?php

declare(strict_types=1);

namespace App\Integration\Application\LinkExternalItem;

use App\Integration\Domain\ExternalItemRepository;
use App\Integration\Domain\LinkedComponent;
use App\Order\Application\RequestedLine;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

final readonly class LinkExternalItemHandler
{
    public function __construct(
        private ExternalItemRepository $items,
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<RequestedLine> $lines
     */
    public function __invoke(string $service, string $itemId, array $lines): void
    {
        $item = $this->items->get(Ulid::fromString($itemId));
        if ($item->service() !== $service) {
            throw new NotFound('external_item', $itemId);
        }

        $item->linkAll(array_map(function (RequestedLine $line): LinkedComponent {
            $product = $this->products->get(Ulid::fromString($line->productId));
            $sellable = $product->sellable($line->variant);

            return new LinkedComponent(new ItemKey($product->id(), $sellable->variant), $line->quantity, $sellable->label());
        }, $lines));
        $this->transaction->saveChanges();
    }
}
