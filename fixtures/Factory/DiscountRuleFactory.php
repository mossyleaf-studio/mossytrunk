<?php

declare(strict_types=1);

namespace App\Fixtures\Factory;

use App\Discount\Domain\DiscountRule;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<DiscountRule>
 */
final class DiscountRuleFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return DiscountRule::class;
    }

    protected function defaults(): array
    {
        return [
            'workspace' => WorkspaceFactory::new(),
            'name' => 'Lot',
            'conditions' => [],
            'action' => DiscountAction::fixedPrice(Money::cents(1_000)),
            'validity' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('create')->disableHydration());
    }
}
