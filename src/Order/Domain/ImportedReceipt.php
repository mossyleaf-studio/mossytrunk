<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\NegativeShippingCost;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;

final readonly class ImportedReceipt
{
    /**
     * @param list<AppliedDiscount> $ruleDiscounts
     */
    public function __construct(
        public string $source,
        public string $externalId,
        public string $reference,
        public \DateTimeImmutable $placedAt,
        public Money $charged,
        public Money $shipping,
        public ?PaymentMethod $paymentMethod,
        public ?Money $fee,
        public array $ruleDiscounts,
        public string $discountLabel,
        public CostLabel $feeLabel,
    ) {
        if ($shipping->isNegative()) {
            throw new NegativeShippingCost();
        }
        if (null !== $fee && $fee->isNegative()) {
            throw new NegativeAmount('payment_fee');
        }
    }

    /**
     * @param list<AppliedDiscount> $ruleDiscounts
     */
    public function discounting(array $ruleDiscounts): self
    {
        return new self($this->source, $this->externalId, $this->reference, $this->placedAt, $this->charged, $this->shipping, $this->paymentMethod, $this->fee, $ruleDiscounts, $this->discountLabel, $this->feeLabel);
    }
}
