<?php

declare(strict_types=1);

namespace App\Discount\Presentation\Api;

use App\Discount\Application\ConditionDefinition;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DiscountConditionPayload
{
    /**
     * @param list<DiscountTargetPayload> $targets
     */
    public function __construct(
        #[Assert\Positive(message: 'quantity.atLeastOne')]
        #[Assert\LessThanOrEqual(Limit::QUANTITY, message: 'quantity.tooLarge')]
        public int $quantity = 1,
        #[Assert\Count(min: 1, minMessage: 'discount.condition.targets.atLeastOne')]
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $targets = [],
    ) {
    }

    public function toDefinition(): ConditionDefinition
    {
        return new ConditionDefinition($this->quantity, array_map(static fn (DiscountTargetPayload $target) => $target->toDefinition(), $this->targets));
    }
}
