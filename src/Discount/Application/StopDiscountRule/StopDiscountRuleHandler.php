<?php

declare(strict_types=1);

namespace App\Discount\Application\StopDiscountRule;

use App\Discount\Domain\DiscountRuleRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class StopDiscountRuleHandler
{
    public function __construct(
        private DiscountRuleRepository $rules,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $ruleId): void
    {
        $this->rules->get(Ulid::fromString($ruleId))->stopBefore($this->clock->now());
        $this->transaction->saveChanges();
    }
}
