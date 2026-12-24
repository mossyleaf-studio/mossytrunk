<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\OrderAmountTooLarge;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class RecordedFigures
{
    private const int LARGEST_STORED_AMOUNT = 2_147_483_647;

    /**
     * @param list<array{label: string, amount: int}> $channelCharges
     */
    private function __construct(
        #[ORM\Embedded(class: Money::class, columnPrefix: 'subtotal_')]
        private Money $subtotal,
        #[ORM\Embedded(class: Money::class, columnPrefix: 'discount_total_')]
        private Money $discountTotal,
        #[ORM\Embedded(class: Money::class, columnPrefix: 'total_')]
        private Money $total,
        #[ORM\Embedded(class: Money::class, columnPrefix: 'cost_of_goods_')]
        private Money $costOfGoods,
        #[ORM\Embedded(class: Money::class, columnPrefix: 'supplies_cost_')]
        private Money $suppliesCost,
        #[ORM\Embedded(class: Money::class, columnPrefix: 'channel_costs_')]
        private Money $channelCosts,
        #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
        private array $channelCharges,
    ) {
    }

    /**
     * @param list<OrderLine>       $lines
     * @param list<OrderSupply>     $supplies
     * @param list<AppliedDiscount> $discounts
     */
    public static function of(array $lines, array $supplies, array $discounts, Money $shipping, ChannelBilling $billing): self
    {
        $subtotal = Money::sum(array_map(static fn (OrderLine $line): Money => $line->total(), $lines));
        $discountTotal = AppliedDiscount::total($discounts);
        $total = $subtotal->subtract($discountTotal)->add($shipping);
        $charges = ChannelCharges::on($billing->rates, $total, $billing->feeLabel, $billing->fees);

        $costOfGoods = Money::sum(array_map(static fn (OrderLine $line): Money => $line->cost(), $lines));
        $suppliesCost = Money::sum(array_map(static fn (OrderSupply $supply): Money => $supply->cost(), $supplies));
        $channelCosts = Money::sum(array_map(static fn (OrderCharge $charge): Money => $charge->amount, $charges))->add($billing->postage);

        self::requireStorable($subtotal, $total, $costOfGoods, $suppliesCost, $channelCosts);

        return new self(
            $subtotal,
            $discountTotal,
            $total,
            $costOfGoods,
            $suppliesCost,
            $channelCosts,
            array_map(static fn (OrderCharge $charge): array => $charge->toArray(), $charges),
        );
    }

    public static function requireStorable(Money ...$amounts): void
    {
        if (array_any($amounts, static fn (Money $amount): bool => $amount->amount() > self::LARGEST_STORED_AMOUNT)) {
            throw new OrderAmountTooLarge();
        }
    }

    public function subtotal(): Money
    {
        return $this->subtotal;
    }

    public function discountTotal(): Money
    {
        return $this->discountTotal;
    }

    public function total(): Money
    {
        return $this->total;
    }

    public function costOfGoods(): Money
    {
        return $this->costOfGoods;
    }

    public function suppliesCost(): Money
    {
        return $this->suppliesCost;
    }

    public function channelCosts(): Money
    {
        return $this->channelCosts;
    }

    /**
     * @return list<OrderCharge>
     */
    public function channelCharges(): array
    {
        return array_map(OrderCharge::fromArray(...), $this->channelCharges);
    }

    public function profit(): Money
    {
        return $this->total->subtract($this->costOfGoods)->subtract($this->suppliesCost)->subtract($this->channelCosts);
    }
}
