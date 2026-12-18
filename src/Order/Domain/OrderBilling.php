<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\NegativePostage;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class OrderBilling
{
    #[ORM\Embedded(class: Money::class, columnPrefix: 'shipping_')]
    private Money $shipping;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'postage_')]
    private Money $postage;

    /** @var list<ChannelRate> */
    #[ORM\Column(type: 'channel_rates', options: ['default' => '[]'])]
    private array $channelRates;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $saleFeeLabel;

    /**
     * @param list<ChannelRate> $channelRates
     */
    private function __construct(Money $shipping, Money $postage, array $channelRates, ?string $saleFeeLabel)
    {
        $this->shipping = $shipping;
        $this->postage = $postage;
        $this->channelRates = $channelRates;
        $this->saleFeeLabel = $saleFeeLabel;
    }

    /**
     * @param list<ChannelRate> $rates
     */
    public static function opened(array $rates): self
    {
        return new self(Money::zero(), Money::zero(), $rates, null);
    }

    public function imported(Money $shipping, ?string $feeLabel): self
    {
        return new self($shipping, $this->postage, $this->channelRates, $feeLabel);
    }

    public function stamped(Money $postage): self
    {
        return $postage->isNegative() ? throw new NegativePostage() : new self($this->shipping, $postage, $this->channelRates, $this->saleFeeLabel);
    }

    public function labelled(string $feeLabel): self
    {
        return new self($this->shipping, $this->postage, $this->channelRates, $feeLabel);
    }

    /**
     * @param list<ChannelRate> $rates
     */
    public function chargedAt(array $rates): self
    {
        return new self($this->shipping, $this->postage, $rates, $this->saleFeeLabel);
    }

    /**
     * @param list<ChannelRate> $rates
     */
    public function combined(self $other, array $rates): self
    {
        return new self($this->shipping->add($other->shipping), $this->postage->add($other->postage), $rates, $this->saleFeeLabel ?? $other->saleFeeLabel);
    }

    public function on(?Money $fees): ChannelBilling
    {
        return new ChannelBilling($this->postage, $this->channelRates, $this->saleFeeLabel, $fees);
    }

    public function shipping(): Money
    {
        return $this->shipping;
    }

    public function postage(): Money
    {
        return $this->postage;
    }

    /**
     * @return list<ChannelRate>
     */
    public function rates(): array
    {
        return $this->channelRates;
    }

    public function feeLabel(): ?string
    {
        return $this->saleFeeLabel;
    }
}
