<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\CatalogueIndex;
use App\Product\Application\CreateProductType\MiscellaneousType;
use App\Product\Application\CreateProductType\ProductTypeCreator;
use App\Product\Application\NewProducts;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;
use App\Shared\Domain\Money;

final class CatalogueGrowth
{
    /** @var array<string, Product> */
    private array $created = [];

    /** @var array<string, ProductType> */
    private array $types = [];

    private int $typesCreated = 0;

    private ?ProductType $miscellaneousType = null;

    public function __construct(
        private readonly CatalogueIndex $index,
        private readonly NewProducts $newProducts,
        private readonly ProductTypeRepository $typeRepository,
        private readonly ProductTypeCreator $typeCreator,
        private readonly MiscellaneousType $miscellaneous,
    ) {
    }

    public function wasCreated(Product $product): bool
    {
        return isset($this->created[(string) $product->id()]);
    }

    public function createFor(string $name, ?string $category, Money $sellingPrice): Product
    {
        if (null === $category || '' === trim($category)) {
            return $this->create($name, $sellingPrice, $this->miscellaneousType ??= $this->miscellaneous->get());
        }
        $type = $this->type(trim($category));

        return $this->create(CatalogueIndex::withoutPrefix($name, $type->name()), $sellingPrice, $type);
    }

    public function createdCount(): int
    {
        return \count($this->created);
    }

    public function typesCreatedCount(): int
    {
        return $this->typesCreated;
    }

    private function create(string $name, Money $sellingPrice, ProductType $type): Product
    {
        $product = $this->newProducts->create($name, $sellingPrice, $type);
        $this->index->register($product);
        $this->created[(string) $product->id()] = $product;

        return $product;
    }

    private function type(string $name): ProductType
    {
        $key = mb_strtolower($name);
        if (!isset($this->types[$key])) {
            $existing = $this->typeRepository->findByName($name);
            if (null === $existing) {
                $existing = $this->typeCreator->create($name);
                ++$this->typesCreated;
            }
            $this->types[$key] = $existing;
        }

        return $this->types[$key];
    }
}
