<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Order\Domain\OrderRepository;
use App\Product\Application\NewProducts;
use App\Product\Application\OfferedVariants;
use App\Product\Domain\Exception\SoldWithoutVariant;
use App\Product\Domain\Exception\VariantMovedOntoItself;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\VariantLabel;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class MoveTarget
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private NewProducts $newProducts,
        private OfferedVariants $offered,
        private ClockInterface $clock,
    ) {
    }

    public function of(MoveVariant $command, Product $source): Product
    {
        $target = null === $command->targetProductId ? $this->newProductLike($source, $command) : $this->products->get(Ulid::fromString($command->targetProductId));
        if ($target === $source) {
            throw new VariantMovedOntoItself();
        }

        $targetVariant = OptionalText::of($command->targetVariant);
        $formerFormats = $target->prices()->formats();
        $this->offerVariant($source, $target, $targetVariant);
        $format = $target->prices()->formatOf($targetVariant);
        if (null === $command->targetProductId || ('' !== $format && null === VariantLabel::find($formerFormats, $format))) {
            $target->prices()->byFormat()->carry($source->prices(), OptionalText::of($command->variant), $targetVariant);
        }
        $target->prices()->byFormat()->align([], $this->clock->now());

        return $target;
    }

    private function offerVariant(Product $source, Product $target, ?string $targetVariant): void
    {
        if (null === $targetVariant || null !== $target->variantNamed($targetVariant)) {
            return;
        }
        if (!$target->hasVariants() && $this->orders->sells($target->id())) {
            throw new SoldWithoutVariant($target->displayName());
        }
        $this->offered->carry($source->category(), $target, $targetVariant);
    }

    private function newProductLike(Product $source, MoveVariant $command): Product
    {
        $product = $this->newProducts->create((string) $command->newProductName, $source->prices()->current(OptionalText::of($command->variant)), $source->category());
        $product->bought($source->buyingPrice());

        return $product;
    }
}
