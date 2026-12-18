<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Integration\Domain\ExternalItemRepository;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\Product;
use App\Shared\Application\MovedItemFollower;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\SellableItem;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\StockRepository;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class SalesHistoryMove
{
    /**
     * @param iterable<MovedItemFollower> $followers
     */
    public function __construct(
        private OrderRepository $orders,
        private MovedSales $movedSales,
        private VariantStock $stock,
        private StockRepository $stockItems,
        private ExternalItemRepository $externalItems,
        #[AutowireIterator('app.moved_item_follower')]
        private iterable $followers,
    ) {
    }

    public function __invoke(Product $source, ?string $variant, Product $target, ?string $targetVariant, SellableItem $to): void
    {
        $unitCost = $this->stockItems->find($target->id(), $targetVariant)?->firstPurchaseUnitCost() ?? $target->buyingPrice();

        $this->stock->move($source, $variant, $target, $targetVariant);
        foreach ($this->followers as $follower) {
            $follower->followMove(new ItemKey($source->id(), $variant), $to);
        }
        foreach ($this->orders->selling($source->id()) as $order) {
            $this->movedSales->move($order, $source->id(), $variant, $target, $targetVariant, $unitCost);
        }
        foreach ($this->externalItems->linkedTo($source->id()) as $item) {
            $item->relink(new ItemKey($source->id(), $variant), new ItemKey($target->id(), $to->variant));
        }
    }
}
