<?php

declare(strict_types=1);

namespace App\Discount\Application\DeleteDiscountRule;

use App\Discount\Domain\DiscountRuleRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteDiscountRuleHandler
{
    public function __construct(
        private DiscountRuleRepository $rules,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $ruleId): void
    {
        $this->rules->remove($this->rules->get(Ulid::fromString($ruleId)));
        $this->transaction->saveChanges();
    }
}
