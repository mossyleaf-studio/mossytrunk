<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\CatalogueIndex;
use App\Product\Application\CreateCategory\CategoryCreator;
use App\Product\Application\CreateCategory\MiscellaneousCategory;
use App\Product\Application\NewProducts;
use App\Product\Domain\Category;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Product;
use App\Shared\Domain\Money;

final class CatalogueGrowth
{
    /** @var array<string, true> */
    private array $created;

    /** @var array<string, Category> */
    private array $categories = [];

    private int $categoriesCreated;

    private ?Category $miscellaneousCategory = null;

    public function __construct(
        private readonly CatalogueIndex $index,
        private readonly NewProducts $newProducts,
        private readonly CategoryRepository $categoryRepository,
        private readonly CategoryCreator $categoryCreator,
        private readonly MiscellaneousCategory $miscellaneous,
        ImportTally $kept = new ImportTally(),
    ) {
        $this->created = $kept->createdProducts;
        $this->categoriesCreated = $kept->categoriesCreated;
    }

    /**
     * @return array<string, true>
     */
    public function createdProducts(): array
    {
        return $this->created;
    }

    public function wasCreated(Product $product): bool
    {
        return isset($this->created[(string) $product->id()]);
    }

    public function createFor(string $name, ?string $category, Money $sellingPrice): Product
    {
        if (null === $category || '' === trim($category)) {
            return $this->create($name, $sellingPrice, $this->miscellaneousCategory ??= $this->miscellaneous->get());
        }
        $found = $this->category(trim($category));

        return $this->create(CatalogueIndex::withoutPrefix($name, $found->name()), $sellingPrice, $found);
    }

    public function createdCount(): int
    {
        return \count($this->created);
    }

    public function categoriesCreatedCount(): int
    {
        return $this->categoriesCreated;
    }

    private function create(string $name, Money $sellingPrice, Category $category): Product
    {
        $product = $this->newProducts->create($name, $sellingPrice, $category);
        $this->index->register($product);
        $this->created[(string) $product->id()] = true;

        return $product;
    }

    private function category(string $name): Category
    {
        $key = mb_strtolower($name);
        if (!isset($this->categories[$key])) {
            $existing = $this->categoryRepository->findByName($name);
            if (null === $existing) {
                $existing = $this->categoryCreator->create($name);
                ++$this->categoriesCreated;
            }
            $this->categories[$key] = $existing;
        }

        return $this->categories[$key];
    }
}
