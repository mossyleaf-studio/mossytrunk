<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\DiscountAlreadyGranted;
use App\Order\Domain\Exception\DiscountExceedsSubtotal;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use Symfony\Component\Uid\Ulid;

final readonly class OrderDiscountBook
{
    /**
     * @param list<AppliedDiscount> $discounts
     */
    public function __construct(private array $discounts = [])
    {
    }

    /**
     * @return list<AppliedDiscount>
     */
    public function all(): array
    {
        return $this->discounts;
    }

    public function total(): Money
    {
        return AppliedDiscount::total($this->discounts);
    }

    public function granting(AppliedDiscount $granted, Reference $reference): self
    {
        if (array_any($this->discounts, static fn (AppliedDiscount $discount): bool => $discount->isManual() && null !== $granted->ruleId && $granted->ruleId->equals($discount->ruleId))) {
            throw new DiscountAlreadyGranted($granted->label, $reference->value);
        }

        return new self([...$this->discounts, $granted]);
    }

    public function withdrawing(Ulid $ruleId): self
    {
        return new self(OrderDiscounts::without($this->discounts, $ruleId));
    }

    public function chargedAs(Money $subtotal, Money $charged, string $discountLabel): self
    {
        return new self(OrderDiscounts::chargedAs($this->discounts, $subtotal->subtract($this->total()), $charged, $discountLabel));
    }

    public function labelled(string $discountLabel, Money $amount): self
    {
        return new self(OrderDiscounts::withLabelled($this->discounts, $discountLabel, $amount));
    }

    /**
     * @param list<AppliedDiscount> $ruleDiscounts
     */
    public function withGap(Money $gap, array $ruleDiscounts, string $discountLabel): self
    {
        return new self(OrderDiscounts::withGap($this->discounts, $gap, $ruleDiscounts, $discountLabel));
    }

    public function salesMoved(ItemKey $from, ItemKey $to): self
    {
        return new self(array_map(static fn (AppliedDiscount $discount): AppliedDiscount => $discount->withSalesMoved($from, $to), $this->discounts));
    }

    public function merged(self $other): self
    {
        return new self([...$this->discounts, ...$other->discounts]);
    }

    /**
     * @param list<AppliedDiscount> $calculated
     */
    public function covering(array $calculated): self
    {
        return new self(array_map(static fn (AppliedDiscount $discount): AppliedDiscount => $discount->coveredAs($calculated), $this->discounts));
    }

    public function sameAs(self $other): bool
    {
        return \count($this->discounts) === \count($other->discounts)
            && array_all($this->discounts, static fn (AppliedDiscount $discount, int $index): bool => $discount->sameAs($other->discounts[$index]));
    }

    public function settled(Money $subtotal): self
    {
        return new self(AppliedDiscount::settle($this->discounts, $subtotal));
    }

    public function within(Money $subtotal): self
    {
        return $this->total()->greaterThan($subtotal) ? throw new DiscountExceedsSubtotal() : $this;
    }
}
