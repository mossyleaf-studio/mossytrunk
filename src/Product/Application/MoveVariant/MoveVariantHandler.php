<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Integration\Domain\ExternalItemRepository;
use App\Order\Domain\OrderRepository;
use App\Product\Application\NewProducts;
use App\Product\Domain\Exception\SoldWithoutVariant;
use App\Product\Domain\Exception\VariantMovedOntoItself;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\SellableItem;
use App\Stock\Application\StockKeeper;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class MoveVariantHandler
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private DiscountTargetUpkeep $discountTargets,
        private ExternalItemRepository $externalItems,
        private NewProducts $newProducts,
        private StockKeeper $stock,
        private StockRepository $stockItems,
        private MovedSales $movedSales,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(MoveVariant $command): Ulid
    {
        $source = $this->products->get(Ulid::fromString($command->productId));
        $variant = OptionalText::of($command->variant);
        $source->sellable($variant);

        $target = $this->targetOf($command, $source);
        $targetVariant = OptionalText::of($command->targetVariant);
        $this->offerVariant($target, $targetVariant);
        $to = $target->sellable($targetVariant);
        $unitCost = $this->stockItems->find($target->id(), $targetVariant)?->firstPurchaseUnitCost() ?? $target->buyingPrice();

        foreach ($this->orders->selling($source->id()) as $order) {
            $this->movedSales->move($order, $source->id(), $variant, $target, $targetVariant, $unitCost);
        }
        $this->stock->move($source, $variant, $target, $targetVariant);
        foreach ($this->externalItems->linkedTo($source->id()) as $item) {
            $item->relink($source->id(), $variant, $target->id(), $to->variant);
        }
        $this->retire($source, $variant, $target, $to);

        $this->transaction->commit();

        return $target->id();
    }

    private function targetOf(MoveVariant $command, Product $source): Product
    {
        $target = null === $command->targetProductId ? $this->newProductLike($source, (string) $command->newProductName) : $this->products->get(Ulid::fromString($command->targetProductId));
        if ($target === $source) {
            throw new VariantMovedOntoItself();
        }

        return $target;
    }

    private function offerVariant(Product $target, ?string $targetVariant): void
    {
        if (null === $targetVariant || null !== $target->variantNamed($targetVariant)) {
            return;
        }
        if (!$target->hasVariants() && $this->orders->sells($target->id())) {
            throw new SoldWithoutVariant($target->displayName());
        }
        $target->addVariant($target->type()->offerVariant($targetVariant));
    }

    private function retire(Product $source, ?string $variant, Product $target, SellableItem $to): void
    {
        if (null !== $variant) {
            $source->removeVariant($variant);
        }
        if (null !== $variant && $source->hasVariants()) {
            return;
        }
        $this->discountTargets->productReplaced($source, $variant, $target, $to->variant);
        $this->products->remove($source);
    }

    private function newProductLike(Product $source, string $name): Product
    {
        $product = $this->newProducts->create($name, $source->sellingPrice(), $source->type());
        $product->bought($source->buyingPrice());

        return $product;
    }
}
