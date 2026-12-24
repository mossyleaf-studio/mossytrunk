<?php

declare(strict_types=1);

namespace App\Discount\Presentation\Api;

use App\Discount\Application\DiscountRuleDefinition;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class DiscountRulePayload
{
    /**
     * @param list<DiscountConditionPayload> $conditions
     */
    public function __construct(
        #[Assert\NotBlank(message: 'name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $conditions = [],
        #[Assert\Valid]
        public DiscountActionPayload $action = new DiscountActionPayload(),
        #[Assert\Date(message: 'date.start.invalid')]
        public ?string $startsOn = null,
        #[Assert\Date(message: 'date.end.invalid')]
        public ?string $endsOn = null,
        public bool $manual = false,
    ) {
    }

    #[Assert\Callback]
    public function requireConditionsUnlessManual(ExecutionContextInterface $context): void
    {
        if (!$this->manual && [] === $this->conditions) {
            $context->buildViolation('discount.conditions.atLeastOne')->atPath('conditions')->addViolation();
        }
    }

    public function toDefinition(): DiscountRuleDefinition
    {
        return new DiscountRuleDefinition(
            $this->name,
            array_map(static fn (DiscountConditionPayload $condition) => $condition->toDefinition(), $this->conditions),
            $this->action->kind,
            $this->action->value,
            $this->startsOn,
            $this->endsOn,
            $this->manual,
        );
    }
}
