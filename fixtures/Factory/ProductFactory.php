<?php

declare(strict_types=1);

namespace App\Fixtures\Factory;

use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    protected function defaults(): array
    {
        return [
            'workspace' => WorkspaceFactory::new(),
            'category' => CategoryFactory::new(),
            'reference' => strtoupper(self::faker()->unique()->bothify('PRD-####')),
            'name' => ucfirst(self::faker()->word().' '.self::faker()->word()),
            'sellingPrice' => Money::cents(100 * self::faker()->numberBetween(4, 25)),
            'variants' => [],
            'now' => new \DateTimeImmutable(),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('create')->disableHydration())
            ->afterInstantiate(static function (Product $product): void {
                $product->category()->offerVariants($product->variants());
            });
    }
}
