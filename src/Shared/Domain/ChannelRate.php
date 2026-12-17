<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final readonly class ChannelRate
{
    public function __construct(
        public string $label,
        public ChannelCostKind $kind,
        public int $amount,
    ) {
    }

    /**
     * @param array{label: string, kind: string, amount: int} $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self($stored['label'], ChannelCostKind::from($stored['kind']), $stored['amount']);
    }

    /**
     * @return array{label: string, kind: string, amount: int}
     */
    public function stored(): array
    {
        return ['label' => $this->label, 'kind' => $this->kind->value, 'amount' => $this->amount];
    }

    public function on(Money $orderTotal): OrderCharge
    {
        return new OrderCharge($this->label, $this->kind->on($this->amount, $orderTotal));
    }
}
