<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductType;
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
    public function create(string $name, Money $sellingPrice, ProductType $type, array $variants = []): Product
    {
        $product = Product::create($this->workspace->current(), $this->references->generate($type, $name), $name, $sellingPrice, $type, $this->clock->now(), $this->offered->offer($type, $variants));
        $this->products->add($product);

        return $product;
    }
}
