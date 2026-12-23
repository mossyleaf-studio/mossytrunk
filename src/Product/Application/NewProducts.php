<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

final readonly class NewProducts
{
    public function __construct(
        private ProductRepository $products,
        private ProductReferenceGenerator $references,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<string>       $variants
     * @param array<string, int> $formatPrices
     */
    public function create(string $name, Money $sellingPrice, Category $category, array $variants = [], array $formatPrices = []): Product
    {
        $product = Product::create($this->workspace->current(), $this->references->generate($category, $name), $name, $sellingPrice, $category, $this->clock->now(), $category->spellSold($variants));
        $product->prices()->byFormat()->start($formatPrices);
        $this->products->add($product);

        return $product;
    }
}
