<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use Psr\Clock\ClockInterface;

final readonly class CategoryFormats
{
    public function __construct(private ProductRepository $products, private ClockInterface $clock)
    {
    }

    /**
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    public function gaining(Category $category, \Closure $change): mixed
    {
        $before = $category->variants();
        $result = $change();
        if ([] !== array_diff($category->variants(), $before)) {
            array_map($this->align(...), $this->products->ofCategory($category));
        }

        return $result;
    }

    private function align(Product $product): void
    {
        $prices = $product->prices();
        $held = [];
        foreach ($prices->formats() as $format) {
            $held[$format] = $prices->current($format)->amount();
        }
        if ([] !== $held) {
            $prices->byFormat()->align($held, $this->clock->now());
        }
    }
}
