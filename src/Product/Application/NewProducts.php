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
        private OfferedVariants $offered,
    ) {
    }

    /**
     * @param list<string> $variants
     */
    public function create(string $name, Money $sellingPrice, Category $category, array $variants = []): Product
    {
        $category->unarchiveVariants($variants);
        $product = Product::create($this->workspace->current(), $this->references->generate($category, $name), $name, $sellingPrice, $category, $this->clock->now(), $this->offered->offer($category, $variants));
        $this->products->add($product);

        return $product;
    }
}
