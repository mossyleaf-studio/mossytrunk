<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Order\Exception\NegativeShippingCost;
use App\Domain\Shared\AppliedDiscount;
use App\Domain\Shared\Exception\NegativeAmount;
use App\Domain\Shared\Money;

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
    ) {
        if ($shipping->isNegative()) {
            throw new NegativeShippingCost();
        }
        if (null !== $fee && $fee->isNegative()) {
            throw new NegativeAmount('payment_fee');
        }
    }
}
