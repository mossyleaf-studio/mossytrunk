<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Order\Domain\OrderRepository;
use App\Product\Application\NewProducts;
use App\Product\Application\OfferedVariants;
use App\Product\Domain\Exception\SoldWithoutVariant;
use App\Product\Domain\Exception\VariantMovedOntoItself;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\SellableItem;
use Symfony\Component\Uid\Ulid;

final readonly class MoveVariantHandler
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private DiscountTargetUpkeep $discountTargets,
        private NewProducts $newProducts,
        private SalesHistoryMove $salesHistory,
        private OfferedVariants $offered,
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
        ($this->salesHistory)($source, $variant, $target, $targetVariant, $to);
        $this->retire($source, $variant, $target, $to);

        $this->transaction->saveChanges();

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
        $this->offered->assertTickable([$target], [$targetVariant]);
        $this->offered->add($target, $targetVariant);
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
        $product = $this->newProducts->create($name, $source->sellingPrice(), $source->category());
        $product->bought($source->buyingPrice());

        return $product;
    }
}
