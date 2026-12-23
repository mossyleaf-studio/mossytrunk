<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Order\Domain\Order;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductVariants;
use App\Shared\Domain\VariantLabel;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private StockRepository $stock,
        private DiscountTargetUpkeep $discountTargets,
        private VariantStock $variantStock,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $variant): void
    {
        $products = array_values($this->products->findByIds($productIds));
        if (array_any($products, fn (Product $product): bool => $this->isSold($product->id(), $variant) || $this->isStocked($product->id(), $variant))) {
            throw new VariantSoldOrStocked($variant);
        }
        if ($this->discountTargets->usesVariant(null, $productIds, $variant)) {
            throw new VariantInUse($variant);
        }

        $categories = [];
        foreach ($products as $product) {
            $product->removeVariant($variant);
            $categories[(string) $product->category()->id()] = $product->category();
        }
        $this->variantStock->followVariantsOf($products);
        foreach ($categories as $category) {
            $this->forgetUnused($category, $variant);
        }
    }

    private function isSold(Ulid $productId, string $variant): bool
    {
        return array_any($this->orders->selling($productId), static fn (Order $order): bool => array_any($order->lines(), static fn (OrderLine $line): bool => true === $line->productId()?->equals($productId) && VariantLabel::same($line->variant(), $variant)));
    }

    private function isStocked(Ulid $productId, string $variant): bool
    {
        return array_any($this->stock->ofProduct($productId), static fn (StockItem $item): bool => VariantLabel::same($item->variant(), $variant));
    }

    private function forgetUnused(Category $category, string $variant): void
    {
        $used = array_any($this->products->ofCategory($category), static fn (Product $product): bool => null !== $product->variantNamed($variant))
            || $this->discountTargets->usesVariant($category, [], $variant);
        if (!$used) {
            $category->defineVariants(ProductVariants::of($category->variants())->without($variant)->labels());
        }
    }
}
