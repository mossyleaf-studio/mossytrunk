<?php

declare(strict_types=1);

namespace App\Discount\Application\UpdateDiscountRule;

use App\Discount\Application\DiscountRuleDefinition;
use App\Discount\Application\DiscountRuleParts;
use App\Discount\Domain\DiscountRuleRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateDiscountRuleHandler
{
    public function __construct(
        private DiscountRuleRepository $rules,
        private DiscountRuleParts $parts,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $ruleId, DiscountRuleDefinition $definition): void
    {
        $this->rules->get(Ulid::fromString($ruleId))->redefine(
            $definition->name,
            $this->parts->conditions($definition),
            $this->parts->action($definition),
            $this->parts->validity($definition),
            $this->parts->trigger($definition),
        );

        $this->transaction->saveChanges();
    }
}
