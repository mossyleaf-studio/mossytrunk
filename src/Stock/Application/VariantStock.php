<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\VariantLabel;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class VariantStock
{
    public function __construct(
        private StockRepository $stock,
        private StockCheckRepository $checks,
        private MovedTakings $movedTakings,
    ) {
    }

    public function followVariants(Product $product): void
    {
        $this->follow($product, $this->stock->ofProduct($product->id()));
    }

    /**
     * @param list<Product> $products
     */
    public function followVariantsOf(array $products): void
    {
        $items = $this->stock->ofProducts(array_map(static fn (Product $product): Ulid => $product->id(), $products));
        foreach ($products as $product) {
            $this->follow($product, $items[(string) $product->id()] ?? []);
        }
    }

    /**
     * @param list<StockItem> $items
     */
    private function follow(Product $product, array $items): void
    {
        foreach ($items as $item) {
            if ($product->sells($item->variant())) {
                continue;
            }
            if ($this->switchedBetweenUniqueAndVariants($product, $item->variant())) {
                $this->stock->for($product, $product->variants()[0] ?? null)->absorb($item);
            } elseif (null !== $part = $this->partStillSold($product, $item->variant())) {
                $this->stock->for($product, $part)->absorb($item);
            }
            $this->stock->remove($item);
        }
    }

    public function move(Product $source, ?string $variant, Product $target, ?string $targetVariant): void
    {
        $key = new ItemKey($source->id(), $variant);
        $to = $target->sellable($targetVariant);
        $moment = new Ulid();
        $this->movedTakings->beforeAbsorbing($key, new ItemKey($target->id(), $targetVariant), $moment);
        foreach ($this->checks->countingProduct($source->id()) as $check) {
            $check->move($key, $to, $target->isSupply(), $moment);
        }

        $from = $this->stock->find($source->id(), $variant);
        if (null === $from) {
            return;
        }

        $this->stock->for($target, $targetVariant)->absorb($from);
        $this->stock->remove($from);
    }

    private function partStillSold(Product $product, ?string $variant): ?string
    {
        if (null === $variant || !VariantLabel::isCombination($variant)) {
            return null;
        }
        [$format, $option] = VariantLabel::split($variant, []);

        return $product->variantNamed((string) $format) ?? $product->variantNamed((string) $option);
    }

    private function switchedBetweenUniqueAndVariants(Product $product, ?string $variant): bool
    {
        return (null === $variant) === $product->hasVariants();
    }
}
