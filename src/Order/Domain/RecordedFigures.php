<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class RecordedFigures
{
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
     * @param list<ChannelRate> $rates
     */
    public static function of(OrderFigures $figures, Money $postage, array $rates, ?string $feeLabel, ?Money $fees): self
    {
        $charges = ChannelCharges::on($rates, $figures->total, $feeLabel, $fees);

        return new self(
            $figures->subtotal,
            $figures->discountTotal,
            $figures->total,
            $figures->costOfGoods,
            $figures->suppliesCost,
            Money::sum(array_map(static fn (OrderCharge $charge): Money => $charge->amount, $charges))->add($postage),
            array_map(static fn (OrderCharge $charge): array => $charge->toArray(), $charges),
        );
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
