<?php

declare(strict_types=1);

namespace App\Discount\Application\CreateDiscountRule;

use App\Discount\Application\DiscountRuleDefinition;
use App\Discount\Application\DiscountRuleParts;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountRuleRepository;
use App\Discount\Domain\RuleAllowance;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Symfony\Component\Uid\Ulid;

final readonly class CreateDiscountRuleHandler
{
    public function __construct(
        private DiscountRuleRepository $rules,
        private DiscountRuleParts $parts,
        private Transaction $transaction,
        private WorkspaceContext $workspace,
    ) {
    }

    public function __invoke(DiscountRuleDefinition $definition): Ulid
    {
        RuleAllowance::assertRoomBeside($this->rules->count());
        $rule = DiscountRule::create(
            $this->workspace->current(),
            $definition->name,
            $this->parts->conditions($definition),
            $this->parts->action($definition),
            $this->parts->validity($definition),
            $this->parts->trigger($definition),
        );

        $this->rules->add($rule);
        $this->transaction->saveChanges();

        return $rule->id();
    }
}
