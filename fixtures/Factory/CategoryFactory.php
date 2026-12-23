<?php

declare(strict_types=1);

namespace App\Fixtures\Factory;

use App\Product\Domain\Category;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    protected function defaults(): array
    {
        $name = ucfirst(self::faker()->unique()->word());

        return ['workspace' => WorkspaceFactory::new(), 'name' => $name, 'code' => Category::codeFor($name), 'color' => self::faker()->randomElement(Category::PALETTE)];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('create')->disableHydration());
    }
}
